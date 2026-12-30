<?php

declare(strict_types=1);

// YII2-SHLZ-VISUAL-CONTRACT-001: complete source ownership inventory; browser tests own interaction behavior.
require dirname(__DIR__) . '/bootstrap.php';

$root = dirname(__DIR__, 2);
$failures = [];
$check = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) $failures[] = $message;
};
$views = [
    '_otiz-nav.php', '_otiz-snapshot-list.php', 'activate.php', 'calendar.php',
    'checklist.php', 'completion.php', 'construction-control.php', 'dashboard.php',
    'deadline-certificates.php', 'execution.php', 'installers.php', 'login.php',
    'object-card.php', 'objects.php', 'original-history.php', 'original.php',
    'otiz-snapshot.php', 'otiz.php', 'preopening-error.php', 'roles.php',
    'selection.php', 'users.php',
];

$check(count($views) === 22, 'complete 22-view inventory');
foreach ($views as $view) $check(is_file($root . '/app/YiiRuntime/Views/' . $view), 'active view exists ' . $view);

$css = (string) file_get_contents($root . '/app/YiiRuntime/Assets/pilot.css');
$selection = (string) file_get_contents($root . '/app/YiiRuntime/Views/selection.php');
$snapshot = (string) file_get_contents($root . '/app/YiiRuntime/Views/otiz-snapshot.php');
$calculation = (string) file_get_contents($root . '/app/YiiRuntime/Views/otiz-calculation-v2.php');
$confirmation = (string) file_get_contents($root . '/app/YiiRuntime/Views/_otiz-confirm.php');
$dialogPosition = strpos($selection, '<dialog class="shlz-modal fm2-selection-modal"');
$pickerPosition = strpos($selection, 'data-selection-picker');
$formEnd = strrpos($selection, '</form>');
$check(is_int($dialogPosition) && is_int($pickerPosition) && is_int($formEnd)
    && $pickerPosition < $formEnd && $formEnd < $dialogPosition
    && str_contains(substr($selection, $dialogPosition), 'data-installer-dialog'),
    'workflow dialog uses public modal outside the submitting form');
$check(!str_contains($css, '[data-selection-picker] .fm2-selection-modal'), 'V03 actual sibling dialog owns responsive rules');
$check(!str_contains($css, '.fm2-shell:has(.fm2-otiz)'), 'V05 subject page does not own global shell geometry');
$hasPaymentModal = static function (string $source, string $marker, array $classes): bool {
    return preg_match('/<dialog\s+class="([^"]+)"\s+' . preg_quote($marker, '/') . '(?=[\s<>])/', $source, $match) === 1
        && array_diff($classes, preg_split('/\s+/', $match[1])) === [];
};
$check($hasPaymentModal($snapshot, 'data-otiz-payment-dialog', ['shlz-modal', 'fm2-otiz-payment-dialog', 'fm2-otiz-confirm-dialog']),
    'V04 payment confirmation uses public modal element');
$check(!str_contains($snapshot, 'data-otiz-payment-dialog aria-hidden="true" role="dialog"'), 'V04 no ARIA-only payment dialog');
$check(str_contains($calculation, "\$actions=['payments']; require __DIR__.'/_otiz-confirm.php';"),
    'V04 calculation uses the shared confirmation partial for payments');
$check(str_contains($confirmation, "\$payment = \$action === 'payments';")
    && str_contains($confirmation, "\$group = \$payment ? 'payment' :")
    && $hasPaymentModal($confirmation, 'data-v2-<?=$group?>-dialog', ['shlz-modal', 'fm2-otiz-confirm-dialog']),
    'V04 shared payment confirmation uses public modal element');
$check(preg_match('/\.fm2-otiz-archive\s+:is\(th,td\)[^{]*\{[^}]*text-overflow\s*:\s*ellipsis/s', $css) !== 1, 'V06 financial/history values are not irreversibly ellipsized');

$roles = (string) file_get_contents($root . '/app/YiiRuntime/Views/roles.php');
$check(str_contains($roles, '<details class="fm2-role-entry"') && str_contains($roles, '<summary>')
    && str_contains($roles, 'class="shlz-link"') && !str_contains($roles, '<table'),
    'V01 roles use native keyboard disclosures and public links instead of a wide table');
$tableViews = ['objects.php', 'construction-control.php', 'installers.php', 'users.php', 'otiz.php', 'otiz-snapshot.php', '_otiz-snapshot-list.php', 'deadline-certificates.php'];
foreach ($tableViews as $view) {
    $source = (string) file_get_contents($root . '/app/YiiRuntime/Views/' . $view);
    foreach (['shlz-table-wrap', 'shlz-table__head', 'shlz-table__row', 'shlz-table__cell'] as $token) {
        $check(str_contains($source, $token), 'V01 public data-list token ' . $token . ' in ' . $view);
    }
}

if ($failures !== []) throw new TestFailure('INTENDED_RED visual source ownership: ' . implode(' | ', $failures));
echo "PASS: YII2-SHLZ-VISUAL-CONTRACT-001 source ownership inventory\n";
