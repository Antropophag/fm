<?php
declare(strict_types=1);

// Run the same reader on both immutable images. Never include application code.
// A missing/unreadable file or an unexpected file type is not evidence of compatibility.
function presentationDigest(string $path): string
{
    $hash = hash_init('sha256');
    $source = file_get_contents($path);
    if ($source === false) throw new RuntimeException('view');
    foreach (token_get_all($source, TOKEN_PARSE) as $token) {
        [$type, $bytes] = is_array($token) ? $token : [0, $token];
        if ($type === T_INLINE_HTML) {
            // Only literal heading text. Preserve attributes, PHP expressions,
            // form values, URLs, embedded scripts and all other markup verbatim.
            $bytes = preg_replace('~(<(h[1-6]|title)>)[\p{L}\p{M}\p{N} .,!?():—–-]+(</\2>)~u', '$1#$3', $bytes);
            if ($bytes === null) throw new RuntimeException('markup');
        }
        hash_update($hash, serialize([$type, $bytes]));
    }
    return hash_final($hash);
}

// Build a second digest for the verified path only. Keep the token sequence and
// all PHP expressions. Join HTML across PHP gaps with a reserved marker so an
// attribute split by a PHP expression cannot be mistaken for a new text node.
function viewSurface(string $source): string
{
    if (strpbrk($source, "\0\x01") !== false) return 'raw:' . $source;
    $tokens = token_get_all($source, TOKEN_PARSE);
    $keepSpaces = preg_match('/__LINE__|__halt_compiler/i', $source);
    $code = [];
    $html = '';
    foreach ($tokens as $token) {
        [$type, $bytes] = is_array($token) ? $token : [0, $token];
        if ($type === T_WHITESPACE && !$keepSpaces) continue;
        if ($type === T_INLINE_HTML) {
            $code[] = [$type];
            $html .= $bytes;
        } else {
            $code[] = [$type, $bytes];
            $html .= "\0";
        }
    }
    // Do not interpret raw text, templates, embedded languages or editable HTML.
    // Keep dt and h3 intact: otiz.js selects proof rows by their displayed text.
    if (!preg_match('~<(?:script|style|textarea|template|svg|math|xmp|iframe|noscript|plaintext)\b|contenteditable~i', $source)) {
        $pattern = <<<'HTML'
~<!--.*?(?:-->|\z)(*SKIP)(*F)
|<(?<control>(?i:select|option|datalist|button))\b.*?(?:</\k<control>\s*>|\z)(*SKIP)(*F)
|(?<open><(?<tag>h[12456]|title|p|th|caption|legend|label|span|strong|small|summary)(?:\x20(?:class|scope|role)="[a-zA-Z0-9_ -]+")*>)
 [\p{L}][\p{L}\p{M}\p{N} .,!?():;«»…—–-]{0,499}(?<close></\k<tag>>)
|<(?:[^"'<>]++|"[^"]*"|'[^']*')*>(*SKIP)(*F)~usx
HTML;
        $html = preg_replace_callback($pattern, static fn(array $m) => $m['open']."\x01text\x01".$m['close'], $html);
        if ($html === null) return 'raw:' . $source;
    }
    return 'view:' . serialize([$code, $html]);
}

function scriptSurface(string $source): string
{
    // Only whole-line, literal DOM writes. Do not cross block comments, escaped
    // line breaks or multiline template strings. Preserve receiver and quotes.
    if (str_contains($source, "\0") || str_contains($source, '/*') || str_contains($source, '\\`')
        || preg_match('~\\\\\\R~', $source)) return 'raw:' . $source;
    // Some views use the visible label as a state discriminator (preopening.js).
    if (preg_match('~\.(?:textContent|innerText)(?:\.trim\(\))?\s*(?:[!=]=|\.includes\()~', $source)) return 'raw:' . $source;
    foreach (explode("\n", $source) as $line) {
        if (substr_count($line, '`') % 2 !== 0) return 'raw:' . $source;
    }
    $pattern = <<<'JS'
~^([ \t]*[a-zA-Z_$][a-zA-Z0-9_$]*\.textContent[ \t]*=[ \t]*(["']))[\p{L}][\p{L}\p{M}\p{N} .,!?():;«»…—–-]{0,499}(\2;[ \t]*\r?)$~mu
JS;
    $normalized = preg_replace_callback($pattern, static fn(array $m) => $m[1]."\0text\0".$m[3], $source);
    return $normalized === null ? 'raw:' . $source : 'script:' . $normalized;
}

// Only the guards between validated object membership and appending a recipient
// may vary. Each operand has two possible outcomes, all exercised by the probe.
// This is a closed grammar, not a blacklist of PHP effects. Never eval the source.
function reportSelectionSurface(string $source): string
{
    $before = 'if (!isset($allowedObjects[$objectId])) continue;';
    $after = '$filteredRecipients[] = $recipient;';
    if (substr_count($source, $before) !== 1 || substr_count($source, $after) !== 1) return $source;
    $start = strpos($source, $before) + strlen($before);
    $end = strpos($source, $after);
    if ($end <= $start || $end - $start > 1024) return $source;
    $guards = substr($source, $start, $end - $start);
    $grammar = <<<'PCRE'
~\A\s*+(?:if\s*+\(\s*+(?&expr)\s*+\)\s*+continue;\s*+){1,2}\z
(?(DEFINE)
  (?<expr> (?&term) (?:\s*+(?:&&|\|\|)\s*+(?&term))* )
  (?<term> (?:!\s*+)* (?:
      \$selected\['(?:excludeDismissed|onlyReserved)'\]
    | \(\$recipient\['employment'\]\s*+\?\?\s*+null\)\s*+===\s*+'dismissed'
    | \$reserved\s*+(?:<=|===|>)\s*+0
    | \(\s*+(?&expr)\s*+\)
  ))
)~xD
PCRE;
    if (preg_match($grammar, $guards) !== 1) return $source;
    return substr_replace($source, "\0recipient-guards\0", $start, $end - $start);
}

// Additional comparison only. Never erase executable differences from the full digest.
function pairSurface(string $name, string $source): string
{
    if (preg_match('~^app/YiiRuntime/Views/[^/]+\.php$~D', $name)) return viewSurface($source);
    if (preg_match('~^app/YiiRuntime/Assets/(?!field-offline|checklist-sw)[a-z0-9-]+\.js$~D', $name)
        && $name !== 'app/YiiRuntime/Assets/search-suggestions.js') return scriptSurface($source);
    if ($name === 'app/Otiz/OtizCalculationReportFilter.php') {
        // Only a list of inert, single-quoted completion labels, not arbitrary PHP.
        $pattern = "~return is_string\\(\\\$status\\) && in_array\\(\\\$status, \\['[\\p{L} -]{1,60}'(?:, '[\\p{L} -]{1,60}'){0,15}\\], true\\);~u";
    } elseif ($name === 'app/YiiRuntime/Assets/search-suggestions.js') {
        $pattern = '~timer = setTimeout\\(load, [1-9][0-9]{2}\\);~';
    } else {
        return $source;
    }
    $normalized = preg_replace($pattern, "\0pair-v2\0", $source, -1, $count);
    if ($normalized === null || $count !== 1 || str_contains($source, "\0")) return 'raw:' . $source;
    if ($name === 'app/Otiz/OtizCalculationReportFilter.php') {
        $normalized = reportSelectionSurface($normalized);
    }
    return 'normalized:' . $normalized;
}

function runtimeFingerprint(string $root): string
{
    $root = rtrim($root, '/');
    foreach (['app/InstallationProcess/ProductionPilotMigrationCatalogue.php', 'app/RuntimeRestore/RuntimeRecovery.php',
              'bin/fmonitor2-runtime-check.php', 'composer.lock', 'public/runtime.php', 'deploy/runtime/php.ini',
              'vendor/autoload.php'] as $required) {
        if (!is_file("$root/$required")) throw new RuntimeException('layout');
    }
    $files = [];
    $surface = [];
    $tree = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($tree as $file) {
        if ($file->isLink() || !$file->isFile() || !$file->isReadable()) throw new RuntimeException('file');
        $name = substr($file->getPathname(), strlen($root) + 1);
        $mode = $file->getPerms() & 0777;
        if (preg_match('~^(?:app/YiiRuntime/Assets|public/help)/[A-Za-z0-9_./-]+\.(?:css|png|jpe?g|webp|woff2?)$~D', $name)
            && ($mode & 0111) === 0) {
            // Include the path: removing or renaming an asset breaks old pages.
            $digest = 'static';
        } elseif (preg_match('~^app/YiiRuntime/Views/[^/]+\.php$~D', $name)) {
            $digest = presentationDigest($file->getPathname());
        } else {
            $digest = hash_file('sha256', $file->getPathname());
            if ($digest === false) throw new RuntimeException('read');
        }
        $files[$name] = [$mode, $digest];
        if ($name === 'app/Otiz/OtizCalculationReportFilter.php'
            || preg_match('~^app/YiiRuntime/(?:Views/[^/]+\.php|Assets/[a-z0-9-]+\.js)$~D', $name)) {
            $bytes = file_get_contents($file->getPathname());
            if ($bytes === false) throw new RuntimeException('surface');
            $surface[$name] = [$mode, hash('sha256', pairSurface($name, $bytes))];
        }
    }
    // External components used by the web and CLI processes are not assets
    // of this release. Their bytes, including compiled UI bundles, must match.
    foreach (['/workspace/shlz-ui/packages', '/usr/local/etc/php/conf.d', '/usr/local/lib/php/extensions'] as $dir) {
        $external = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($external as $file) {
            if ($file->isLink() || !$file->isFile()) throw new RuntimeException('external');
            $digest = hash_file('sha256', $file->getPathname());
            if ($digest === false) throw new RuntimeException('external');
            $files[$file->getPathname()] = $digest;
        }
    }
    foreach (['/var/lib/dpkg/status', PHP_BINARY, '/usr/local/sbin/php-fpm', '/usr/sbin/nginx'] as $binary) {
        $digest = hash_file('sha256', $binary);
        if ($digest === false) throw new RuntimeException('platform');
        $files[$binary] = $digest;
    }
    ksort($files, SORT_STRING);
    $full = hash('sha256', serialize([PHP_VERSION, $files]));
    if (($GLOBALS['argv'][1] ?? '') !== '--groups') return $full;

    // Fixed order shared with hybrid_changes. Never emit paths or file contents.
    $groups = array_fill(0, 8, []);
    foreach ($files as $name => $entry) {
        $index = match (true) {
            $name === 'app/Otiz/OtizCalculationReportFilter.php' => 7,
            str_starts_with($name, 'app/Jobs/') => 0,
            str_starts_with($name, 'app/YiiRuntime/Views/') => 1,
            str_ends_with($name, '.js') && !str_starts_with($name, '/') && !str_starts_with($name, 'vendor/') => 2,
            str_starts_with($name, 'app/') && str_ends_with($name, '.php') => 3,
            str_starts_with($name, 'vendor/'), str_starts_with($name, 'composer.'), str_starts_with($name, '/workspace/shlz-ui/') => 4,
            str_starts_with($name, '/'), str_starts_with($name, 'deploy/'), str_starts_with($name, 'config/') => 5,
            default => 6,
        };
        $groups[$index][$name] = $entry;
    }
    $groups[] = array_replace($files, $surface);
    return $full . ':' . implode(':', array_map(static fn(array $group) => hash('sha256', serialize($group)), $groups));
}

try {
    echo runtimeFingerprint('/workspace/fmonitor-2'), "\n";
} catch (Throwable) {
    fwrite(STDERR, "Unsupported runtime for automatic admission\n");
    exit(1);
}
