<?php

declare(strict_types=1);

// YII2-SHLZ-VISUAL-CONTRACT-001 V07/V08: explicit ownership inventory for secondary forms and common overlays.
require dirname(__DIR__) . '/bootstrap.php';

$root = dirname(__DIR__, 2);
$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};
$view = static fn(string $name): string => (string) file_get_contents($root . '/app/YiiRuntime/Views/' . $name);

$certificates = $view('deadline-certificates.php');
foreach (['certificateDate', 'newDeadline', 'correctionReason', 'pdf'] as $name) {
    $expect(preg_match('/<label class="shlz-field"[^>]*>[\s\S]*?<[^>]+name="' . preg_quote($name, '/') . '"/u', $certificates) === 1, 'V07 deadline certificate field ' . $name . ' uses one shared Field');
}

$users = $view('user-editor.php');
$expect(preg_match('/<label class="shlz-field"[^>]*>[\s\S]*?<input[^>]+name="legacyUserId"/u', $users) === 1, 'V07 legacy identity link uses shared Field');

$checklist = $view('checklist.php');
foreach (['data-bulk-dialog', 'data-reason-dialog', 'data-installer-dialog'] as $marker) {
    $expect(preg_match('/<dialog[^>]*class="[^"]*shlz-modal[^"]*"[^>]*' . $marker . '/u', $checklist) === 1, 'V08 checklist dialog uses public modal ' . $marker);
}
$expect(!str_contains($checklist, 'class="fm2-toast"'), 'V08 checklist does not own a local common toast primitive');

foreach (['objects.php', 'construction-control.php'] as $entry) {
    $source = $view($entry);
    $expect(substr_count($source, '/_inspection-dialog.php') === 1 && !str_contains($source, 'data-inspection-dialog'), "$entry: use the common inspection dialog once");
}
$objects = $view('_inspection-dialog.php');
$expect(preg_match('/<dialog[^>]*class="[^"]*shlz-modal[^"]*"[^>]*data-inspection-dialog/u', $objects) === 1, 'V08 inspection dialog uses public modal');

// Discover new templates automatically. Native selects belong only to the shared
// choice renderer's no-JS fallback, not to individual screens.
$templates = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app/YiiRuntime/Views'));
foreach ($templates as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') continue;
    $source = (string) file_get_contents($file->getPathname());
    $name = $file->getFilename();
    $expect(!preg_match('/<select\b|(?:Html|BaseHtml)::(?:active)?(?:dropDownList|listBox)\s*\(/i', $source), "$name: use ViewSupport::choice");
    $expect(!preg_match('/\brole\s*=\s*["\'](?:combobox|listbox|option)["\']|\bdata-shlz-select\b/i', $source), "$name: do not hand-build a picker");
    preg_match_all('/\bHtml::(?:active)?(?:input|textInput|passwordInput|textarea|radio|checkbox)\s*\((.*?)\)\s*\?>/is', $source, $helpers);
    foreach ($helpers[1] as $args) {
        $expect((bool) preg_match('/["\']class["\']\s*=>\s*["\']shlz-(?:input|textarea|radio|checkbox)\b/', $args), "$name: unstyled Yii field helper");
    }
    $html = '';
    foreach (token_get_all($source) as $token) {
        if (is_array($token) && $token[0] === T_INLINE_HTML) $html .= $token[1];
    }
    preg_match_all('/<(input|textarea|dialog)\b[^>]*>/i', $html, $tags, PREG_SET_ORDER);
    foreach ($tags as [$tag, $element]) {
        preg_match('/\stype\s*=\s*["\']?([\w-]+)/i', $tag, $type);
        preg_match('/\sclass\s*=\s*(["\'])(.*?)\1/is', $tag, $classes);
        $tokens = preg_split('/\s+/', trim($classes[2] ?? ''));
        $kind = strtolower($element) === 'input' ? strtolower($type[1] ?? 'text') : strtolower($element);
        // File chooser activation and hidden submitted values are native by design.
        if (in_array($kind, ['hidden', 'file'], true)) continue;
        $allowed = match ($kind) {
            'dialog' => ['shlz-modal', 'shlz-drawer'],
            'radio' => ['shlz-radio', 'shlz-segment__input'],
            'checkbox' => ['shlz-checkbox'],
            'textarea' => ['shlz-textarea', 'shlz-input'],
            default => ['shlz-input'],
        };
        $expect(array_intersect($tokens, $allowed) !== [], "$name: $kind requires " . implode(' or ', $allowed));
    }
}

if ($failures !== []) throw new TestFailure('INTENDED_RED V07/V08 shared forms and overlays: ' . implode(' | ', $failures));
echo "PASS: YII2-SHLZ-VISUAL-CONTRACT-001 V07/V08 inventory\n";
