<?php
declare(strict_types=1);

namespace FMonitor2\EquipmentReclamation;

use Closure;
use CurlHandle;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class OsTicketClient
{
    private const BASE = 'https://service.shlz.ru/scp/';
    private const MAX_BYTES = 4194304;
    private const FAILED = 'OSTICKET_HTTP_FAILED';
    private const CHANGED = 'OSTICKET_SCHEMA_CHANGED';
    private const AJAX = 'X-Requested-With: XMLHttpRequest';
    private ?CurlHandle $curl = null;
    private ?string $csrf = null;
    private ?string $logout = null;

    /** @param null|Closure(string,string,array,?string):array{status:int,body:string,location?:string} $transport */
    public function __construct(
        #[\SensitiveParameter] private readonly string $username,
        #[\SensitiveParameter] private readonly string $password,
        private readonly ?Closure $transport = null,
    ) {}

    public function changes(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        if ($from > $until) throw new DomainException('OSTICKET_WINDOW_INVALID');
        $this->login();
        return $this->window($from,$until,0);
    }

    private function window(DateTimeImmutable $from,DateTimeImmutable $until,int $depth):array
    {
        try {
            return $this->search($from,$until);
        } catch (DomainException $e) {
            if ($e->getMessage()!=='OSTICKET_INCOMPLETE' || $depth>=3) throw $e;
            // Staff search accepts calendar dates. Never split inside the same source day.
            $nextDay=$from->setTimezone(new DateTimeZone('Europe/Moscow'))->setTime(0,0)->modify('+1 day');
            if ($nextDay>$until) throw $e;
            return array_merge($this->window($from,$nextDay->modify('-1 second'),$depth+1),$this->window($nextDay,$until,$depth+1));
        }
    }

    private function search(DateTimeImmutable $from,DateTimeImmutable $until):array
    {
        $headers = [self::AJAX, 'X-CSRFToken: '.$this->csrf];
        $search = 'ajax.php/tickets/search';
        $form = OsTicketPage::html($this->get($search, $headers));
        $field = json_decode($this->get($search.'/field/lastupdate', $headers), true);
        if (!is_string($field['html'] ?? null)) throw new DomainException(self::CHANGED);
        $moscow = new DateTimeZone('Europe/Moscow');
        $body = OsTicketPage::searchBody($form, OsTicketPage::html($field['html']),
            $from->setTimezone($moscow)->format('d.m.Y'),
            $until->setTimezone($moscow)->modify('+1 day')->format('d.m.Y'));
        $response = $this->request($search, $headers, $body);
        $redirect = match ($response['status']) {
            200 => json_decode($response['body'], true)['redirect'] ?? null,
            302, 303 => $response['location'] ?? null,
            default => throw new DomainException(self::FAILED),
        };
        if (!is_string($redirect) || !preg_match('~^(?:(?:https://service\.shlz\.ru)?/scp/)?(tickets\.php\?queue=adhoc[\w%,.-]*)$~D', $redirect, $match)) {
            throw new DomainException(self::CHANGED);
        }
        $next = $match[1];
        $seen = [];
        $probe = null;
        $records = [];
        $utc = new DateTimeZone('UTC');
        $start = $from->setTimezone($utc)->format('Y-m-d H:i:s');
        $end = $until->setTimezone($utc)->format('Y-m-d H:i:s');
        for ($page = 1; $next !== null; $page++) {
            if ($page > 200) throw new DomainException('OSTICKET_INCOMPLETE');
            $listing = OsTicketPage::listing(OsTicketPage::html($this->get($next)), $page, count($seen), $probe);
            $probe = $listing['probe'] ?? null;
            foreach ($listing['tickets'] as $id => $number) {
                if (isset($seen[$id]) || count($seen) >= 5000) throw new DomainException('OSTICKET_INCOMPLETE');
                $seen[$id] = true;
                $item = $this->byId($id);
                if ($item['number'] !== $number) throw new DomainException('OSTICKET_ID_CONFLICT');
                $updated = $item['updatedAt'];
                if ($updated === null || ($updated >= $start && $updated <= $end)) $records[] = $item;
            }
            $next = $listing['next'];
        }
        return $records;
    }

    /** Lookup also returns partial matches. Never treat its display id as a ticket_id. */
    public function findByNumber(string $number): ?array
    {
        $this->login();
        $json = $this->get('ajax.php/tickets/lookup?q='.rawurlencode($number), [self::AJAX]);
        $matches = json_decode($json, true);
        if (!is_array($matches) || !array_is_list($matches)) throw new DomainException(self::CHANGED);
        $ids = [];
        foreach ($matches as $match) {
            if (!is_string($match['value'] ?? null)) throw new DomainException(self::CHANGED);
            if ($match['value'] !== $number) continue;
            $id = $match['ticket_id'] ?? null;
            if (!is_int($id) || $id < 1) throw new DomainException(self::CHANGED);
            $ids[$id] = true;
        }
        if (count($ids) !== 1) return null;
        $ticket = $this->byId(array_key_first($ids));
        if ($ticket['number'] !== $number) throw new DomainException('OSTICKET_ID_CONFLICT');
        return $ticket;
    }

    public function byId(int $id): array
    {
        if ($id < 1) throw new DomainException('OSTICKET_INVALID_ID');
        $this->login();
        return OsTicketPage::card(OsTicketPage::html($this->get('tickets.php?id='.$id)), $id);
    }

    public function close(): void
    {
        try {
            if ($this->logout !== null) {
                $status = $this->request($this->logout)['status'];
                if (!in_array($status, [200, 302, 303], true)) throw new DomainException(self::FAILED);
            }
        } finally {
            $this->csrf = $this->logout = $this->curl = null;
        }
    }

    private function login(): void
    {
        if ($this->csrf !== null) return;
        if ($this->username === '' || $this->password === '') throw new DomainException('OSTICKET_AUTH_FAILED');
        // This deployment serves the initial staff form with 422 even before credentials are submitted.
        $form=$this->request('login.php');
        if (!in_array($form['status'],[200,422],true)) throw new DomainException(self::FAILED);
        $page = OsTicketPage::html($form['body']);
        $token = $page->querySelector('input[name="__CSRFToken__"]')?->getAttribute('value');
        if (!$token) throw new DomainException(self::CHANGED);
        $response = $this->request('login.php', [self::AJAX], http_build_query([
            '__CSRFToken__' => $token, 'do' => 'scplogin', 'userid' => $this->username,
            'passwd' => $this->password, 'ajax' => 1,
        ], '', '&'));
        if (in_array($response['status'], [401, 403, 422, 429], true)) throw new DomainException('OSTICKET_AUTH_FAILED');
        if ($response['status'] !== 200) throw new DomainException(self::FAILED);
        $login = json_decode($response['body'], true);
        if (!isset($login['status'])) throw new DomainException(self::CHANGED);
        if (!in_array($login['status'], [302, '302'], true)) throw new DomainException('OSTICKET_AUTH_FAILED');
        $queue = OsTicketPage::html($this->get('tickets.php?queue=1'));
        $href = $queue->querySelector('a[href*="logout.php"]')?->getAttribute('href') ?? '';
        if (!preg_match('~^(?:/scp/)?(logout\.php(?:\?[^\s#]+)?)$~D', $href, $match)) throw new DomainException(self::CHANGED);
        $this->logout = $match[1];
        $csrf = $queue->querySelector('meta[name="csrf_token"]')?->getAttribute('content');
        if (!$csrf || preg_match('/[\x00-\x20\x7f]/', $csrf)) throw new DomainException(self::CHANGED);
        $this->csrf = $csrf;
    }

    private function get(#[\SensitiveParameter] string $path, #[\SensitiveParameter] array $headers = []): string
    {
        $response = $this->request($path, $headers);
        if ($response['status'] !== 200) throw new DomainException(self::FAILED);
        return $response['body'];
    }

    private function request(#[\SensitiveParameter] string $path, #[\SensitiveParameter] array $headers = [], #[\SensitiveParameter] ?string $body = null): array
    {
        $url = self::BASE.$path;
        if ($body !== null) $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        try {
            $result = $this->transport === null ? $this->send($url, $headers, $body)
                : ($this->transport)($body === null ? 'GET' : 'POST', $url, $headers, $body);
        } catch (\Throwable) {
            throw new DomainException(self::FAILED);
        }
        if (!is_int($result['status'] ?? null) || !is_string($result['body'] ?? null) || strlen($result['body']) > self::MAX_BYTES) {
            throw new DomainException(self::FAILED);
        }
        return $result;
    }

    private function send(string $url, array $headers, ?string $body): array
    {
        // Request options reset per transfer, cookies stay on this handle only.
        $curl = $this->curl ??= curl_init();
        curl_reset($curl);
        $content = '';
        $options = [
            CURLOPT_URL => $url, CURLOPT_COOKIEFILE => '', CURLOPT_HTTPHEADER => $headers,
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$content): int {
                if (strlen($content) + strlen($chunk) > self::MAX_BYTES) return 0;
                $content .= $chunk;
                return strlen($chunk);
            },
        ];
        if ($body !== null) $options[CURLOPT_POSTFIELDS] = $body;
        if (!curl_setopt_array($curl, $options) || curl_exec($curl) !== true) throw new DomainException(self::FAILED);
        return ['status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'body' => $content,
            'location' => curl_getinfo($curl, CURLINFO_REDIRECT_URL)];
    }
}
