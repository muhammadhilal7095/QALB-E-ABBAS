<?php
/* GET /api/forecast.php — the team's own long-term forecast for the cards at the end of /stock-exchange.
   Entered in Admin → Members → "Long-term forecast". Only markets with something filled in are returned. */
declare(strict_types=1);
require __DIR__ . '/_lib.php';

$out = [];
foreach (qa_forecast_list() as $k => $label) {
    $f = (array)(qa_settings()['forecasts'][$k] ?? []);
    if (implode('', array_map(fn($x) => trim((string)($f[$x] ?? '')), ['dir', 'low', 'high', 'target', 'note'])) === '') continue;   // nothing entered
    $out[] = ['k' => $k, 'name' => $label[0], 'pair' => $label[1], 'dir' => (string)($f['dir'] ?? ''), 'low' => (string)($f['low'] ?? ''), 'high' => (string)($f['high'] ?? ''),
        'target' => (string)($f['target'] ?? ''), 'note' => (string)($f['note'] ?? '')];
}
header('Cache-Control: public, max-age=300');
qa_json(200, ['ok' => (bool)$out, 'updated' => (string)(qa_settings()['forecastsAt'] ?? ''), 'items' => $out]);
