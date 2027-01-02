<?php
declare(strict_types=1);

use FMonitor2\EquipmentReclamation\OsTicketClient;

require dirname(__DIR__).'/bootstrap.php';

// Synthetic staff responses only. The transport never opens a connection.
function sourceResponses(): array
{
    $card = '<title>Заявка #00A7</title><table>
        <tr><th>Статус:</th><td>Открыта</td><th>Дата создания:</th><td>01.03.2026 02:05</td></tr>
        <tr><td>Категория заявки:</td><td>Рекламации</td></tr>
        <tr><th>Зав.номер лифта XXXXX.XX:</th><td>00002.01, 00001.02</td></tr>
        <tr><td>Тип несоответствия:</td><td>Замена &amp; проверка</td></tr>
        <tr><th>Контакт:</th><td>discard</td></tr></table>';
    $dates = '';
    foreach (range(1, 6) as $index) $dates .= '<input class="dp" name="day_'.$index.'">';
    $field = '<input name="enabled_8" value="1" type="checkbox"><select name="mode_7"><option value="between">диапазон</option></select>'.$dates;
    $responses = [
        'GET login.php' => '<input type="hidden" name="__CSRFToken__" value="login-test">',
        'POST login.php' => '{"status":302}',
        'GET tickets.php?queue=1' => '<meta name="csrf_token" content="queue-test"><a href="/scp/logout.php?auth=end-test">выход</a>',
        'GET ajax.php/tickets/search' => '<form><input type="hidden" name="fields[]" value="topic"><input type="hidden" name="key_1" value="v"></form>',
        'GET ajax.php/tickets/search/field/lastupdate' => json_encode(['html' => $field]),
        'POST ajax.php/tickets/search' => '{"redirect":"tickets.php?queue=adhoc"}',
        'GET tickets.php?queue=adhoc' => 'Показано&nbsp;1 - 1 of about 500 <a class="preview" href="/scp/tickets.php?id=51">00A7</a>
            <a href="tickets.php?queue=151&amp;p=2">2</a>',
        'GET tickets.php?id=51' => $card,
        'GET tickets.php?queue=151&p=2' => 'Показано 2 - 3 of 3 <a class="preview" href="tickets.php?id=56">#008</a>
            <a class="preview" href="tickets.php?id=59">009</a>',
        'GET tickets.php?id=56' => strtr($card, ['00A7' => '008', 'Рекламации' => 'Общий вопрос',
            '</table>' => '<tr><th>Последнее обновление:</th><td>02.03.2026 03:00:00</td></tr></table>']),
        'GET tickets.php?id=59' => strtr($card, ['00A7' => '009', 'Открыта' => 'Закрыта',
            '</table>' => '<tr><th>Последнее обновление:</th><td>02.03.2026 03:00:01</td></tr>
            <tr><td>Дата Закрытия:</td><td>02.03.2026 03:00:01</td></tr></table>']),
        'GET logout.php?auth=end-test' => '',
    ];
    return array_map(static fn(string $body) => ['status' => 200, 'body' => $body], $responses);
}

function mockSource(array $responses, array &$calls): OsTicketClient
{
    $http = static function (string $method, string $url, array $headers, ?string $body) use ($responses, &$calls): array {
        $base = 'https://service.shlz.ru/scp/';
        if (!str_starts_with($url, $base)) throw new TestFailure('Unapproved origin');
        $key = $method.' '.substr($url, strlen($base));
        parse_str($body ?? '', $form);
        $calls[] = [$key, $headers, $form];
        $response = $responses[$key] ?? throw new RuntimeException('unexpected request');
        if ($response instanceof Throwable) throw $response;
        return $response;
    };
    return new OsTicketClient('synthetic', 'demo&pass', $http);
}

$from = new DateTimeImmutable('2026-02-28 23:00:00Z');
$until = new DateTimeImmutable('2026-03-02 00:00:00Z');
$responses = sourceResponses();
$calls = [];
$client = mockSource($responses, $calls);
$records = $client->changes($from, $until);
$closed = $client->byId(59);
$client->close();
$client->close();
assertSameValue(['00A7', '008'], array_column($records, 'number'), 'All categories, inclusive exact UTC bound; exclude later update');
assertSameValue([
    'number' => '00A7', 'ticketId' => 51, 'category' => 'Рекламации', 'status' => 'Открыта',
    'reason' => 'Замена & проверка', 'createdAt' => '2026-02-28 23:05:00', 'updatedAt' => null,
    'closedAt' => null, 'factoryNumbers' => ['00001.02', '00002.01'],
], $records[0], 'Card without explicit Last Update, no extra data');
assertSameValue('2026-03-02 00:00:01', $closed['closedAt'], 'Direct lookup with closure time');
assertSameValue(true, in_array('X-Requested-With: XMLHttpRequest', $calls[1][1], true), 'AJAX login');
assertSameValue(['__CSRFToken__'=>'login-test', 'do'=>'scplogin', 'userid'=>'synthetic', 'passwd'=>'demo&pass', 'ajax'=>'1'], $calls[1][2], 'Login form');
assertSameValue(true, in_array('X-CSRFToken: queue-test', $calls[5][1], true), 'CSRF from staff queue');
assertSameValue(['fields'=>['topic','lastupdate'], 'key_1'=>'v', 'enabled_8'=>'1', 'mode_7'=>'between',
    'day_5'=>'01.03.2026', 'day_6'=>'03.03.2026'], $calls[5][2], 'Dynamic field names, Moscow dates');
assertSameValue([...array_slice(array_keys($responses), 0, -1), 'GET tickets.php?id=59', 'GET logout.php?auth=end-test'], array_column($calls, 0), 'One session, no extra requests');

$withoutReason = $responses;
$withoutReason['GET tickets.php?id=51']['body'] = str_replace(
    '<tr><td>Тип несоответствия:</td><td>Замена &amp; проверка</td></tr>', '', $responses['GET tickets.php?id=51']['body']
);
$calls = [];
$client = mockSource($withoutReason, $calls);
$expected = $records;
$expected[0]['reason'] = '';
assertSameValue($expected, $client->changes($from, $until), 'Missing reason preserves the reclamation and subsequent pages');
$client->close();

$cases = [
    ['GET tickets.php?id=51', ['status'=>200, 'body'=>str_replace('Зав.номер лифта XXXXX.XX:', 'Unknown:', $responses['GET tickets.php?id=51']['body'])], 'OSTICKET_SCHEMA_CHANGED'],
    ['POST login.php', ['status'=>200, 'body'=>'{"status":401,"message":"demo&pass"}'], 'OSTICKET_AUTH_FAILED'],
    ['GET ajax.php/tickets/search/field/lastupdate', ['status'=>200,'body'=>'{"html":"gone"}'], 'OSTICKET_SCHEMA_CHANGED'],
    ['POST ajax.php/tickets/search', ['status'=>302, 'location'=>'https://invalid.test/scp/tickets.php?queue=adhoc', 'body'=>''], 'OSTICKET_SCHEMA_CHANGED'],
    ['GET tickets.php?queue=adhoc', ['status'=>200, 'body'=>'<form>login-test</form>'], 'OSTICKET_SCHEMA_CHANGED'],
    ['GET tickets.php?queue=adhoc', ['status'=>200, 'body'=>'Показано 1 - 1 of about 500 <a class="preview" href="tickets.php?id=51">00A7</a>'], 'OSTICKET_INCOMPLETE'],
    ['GET tickets.php?id=51', $responses['GET tickets.php?id=56'], 'OSTICKET_ID_CONFLICT'],
    ['GET tickets.php?queue=151&p=2', new RuntimeException('queue-test'), 'OSTICKET_HTTP_FAILED'],
    ['GET tickets.php?queue=151&p=2', ['status'=>200, 'body'=>'Показано 2 - 2 of about 500
        <a class="preview" href="tickets.php?id=56">008</a>
        <a href="tickets.php?queue=151&amp;p=9&amp;p=3">3</a>'], 'OSTICKET_INCOMPLETE'],
    ['GET tickets.php?queue=151&p=2', ['status'=>302, 'location'=>'/scp/login.php', 'body'=>''], 'OSTICKET_HTTP_FAILED'],
    ['GET tickets.php?queue=151&p=2', ['status'=>200, 'body'=>str_repeat('x', 4194305)], 'OSTICKET_HTTP_FAILED'],
    ['GET tickets.php?queue=151&p=2', $responses['GET tickets.php?queue=adhoc'], 'OSTICKET_INCOMPLETE'],
    ['GET tickets.php?id=56', ['status'=>200, 'body'=>'<title>Заявка #008</title>'], 'OSTICKET_SCHEMA_CHANGED'],
];
foreach ($cases as [$key, $response, $error]) {
    $calls = [];
    $client = mockSource([$key => $response] + $responses, $calls);
    try {
        $client->changes($from, $until);
        throw new TestFailure('Unexpected success: '.$key);
    } catch (DomainException $e) {
        assertSameValue($error, $e->getMessage(), 'Only safe diagnostics for '.$key);
        assertSameValue(null, $e->getPrevious(), 'No underlying credentials in exception chain');
    } finally {
        $client->close();
    }
    assertSameValue($key === 'POST login.php' ? $key : 'GET logout.php?auth=end-test', end($calls)[0], 'Terminate on failure');
}
$calls = [];
$client = mockSource([
    'POST ajax.php/tickets/search' => ['status'=>302, 'location'=>'/scp/tickets.php?queue=adhoc', 'body'=>''],
    'GET tickets.php?queue=adhoc' => ['status'=>200,'body'=>'Показано 0 - 0 of 0'],
] + $responses, $calls);
assertSameValue([], $client->changes($from, $until), 'Explicit empty range');
$client->close();
// The staff queue can estimate 500 hits even when only one row exists.
$estimated = static fn(int $first,string $rows):array => ['status'=>200,'body'=>
    '<table class="list queue tickets"><thead><tr><th>Заявка</th></tr></thead><tbody>'.$rows.'</tbody><tfoot><tr><td>Выбрать</td></tr></tfoot></table>'.
    'Показано '.$first.' - '.($first+24).' of about 500 <a href="tickets.php?queue=151&amp;p=2">2</a><a href="tickets.php?queue=151&amp;p=3">3</a>'];
$row='<tr><td><a class="preview" href="tickets.php?id=51">00A7</a></td></tr>';
foreach (['short','empty','missing-link','truncated','unexpected-row','wrong-range'] as $case) {
    $calls=[];
    $first=match($case){'empty'=>'','missing-link'=>'<tr><td>changed</td></tr>',default=>$row};
    $second=$estimated($case==='wrong-range'?51:26,$case==='unexpected-row'?$row:'');
    if ($case==='truncated') $second['body']='Показано 26 - 50 of about 500';
    $client=mockSource(['GET tickets.php?queue=adhoc'=>$estimated(1,$first),'GET tickets.php?queue=151&p=2'=>$second]+$responses,$calls);
    try {
        $result=$client->changes($from,$from);
        assertSameValue(true,in_array($case,['short','empty'],true),'reject incomplete queue '.$case);
        assertSameValue($case==='empty'?[]:['00A7'],array_column($result,'number'),'estimated '.$case);
        if ($case==='short') assertSameValue(true,in_array('GET tickets.php?queue=151&p=2',array_column($calls,0),true),'verify empty following page');
    } catch (DomainException $e) {
        assertSameValue(false,in_array($case,['short','empty'],true),'valid estimated page '.$case);
    } finally {$client->close();}
}
// osTicket appends the destination page to the current page parameter.
$calls = [];
$secondPage = 'Показано 2 - 2 of about 500 <a class="preview" href="tickets.php?id=56">008</a>
    <a href="tickets.php?queue=151&amp;p=2&amp;p=1">1</a>
    <a href="tickets.php?queue=151&amp;p=2&amp;p=3">3</a>';
$client = mockSource([
    'GET tickets.php?queue=151&p=2' => ['status'=>200, 'body'=>$secondPage],
    'GET tickets.php?queue=151&p=3' => ['status'=>200, 'body'=>'Показано 3 - 3 of 3 <a class="preview" href="tickets.php?id=59">009</a>'],
] + $responses, $calls);
assertSameValue(['00A7','008','009'], array_column($client->changes($from, $until->modify('+1 second')), 'number'), 'Follow the next page with one canonical p parameter');
$client->close();
$candidate=['value'=>'00A7','id'=>'00A7','ticket_id'=>51];
foreach ([[$candidate,['value'=>'00A70','ticket_id'=>52]],[$candidate,['value'=>'00A7','ticket_id'=>53]],[],[['value'=>'00A7','ticket_id'=>56]]] as $index=>$hits) {
    $calls=[];
    $client=mockSource(['GET ajax.php/tickets/lookup?q=00A7'=>['status'=>200,'body'=>json_encode($hits)]]+$responses,$calls);
    try {
        $ticket=$client->findByNumber('00A7');
        assertSameValue(false,$index===3,'reject mismatched card');
        assertSameValue($index===0?51:null,$ticket['ticketId']??null,'exact unique ticket only');
    } catch (DomainException $error) {
        assertSameValue([3,'OSTICKET_ID_CONFLICT'],[$index,$error->getMessage()],'lookup checks card number');
    } finally {$client->close();}
}
echo "PASS osTicket HTTP source (offline)\n";
