<?php
/**
 * Read-only event-payload reference rendered from docs/payloads.json.
 *
 * @var list<array<string, mixed>> $models
 * @var string|null $updated
 * @var string|null $loadError
 */

/** Infer a display type from a sample value. */
$inferType = static function (mixed $value): string {
    if ($value === null) {
        return 'null';
    }
    if (is_bool($value)) {
        return 'bool';
    }
    if (is_int($value)) {
        return 'int';
    }
    if (is_float($value)) {
        return 'float';
    }
    if (is_string($value)) {
        if (preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2})?)?$/', $value) === 1) {
            return 'datetime';
        }

        return 'string';
    }

    return is_array($value) ? (array_is_list($value) ? 'array' : 'object') : 'mixed';
};

/** Tooltip text for one field: "name · type — explanation". */
$tooltip = static function (string $key, mixed $value, array $fields) use ($inferType): string {
    $meta = is_array($fields[$key] ?? null) ? $fields[$key] : [];
    $type = is_string($meta['type'] ?? null) && $meta['type'] !== ''
        ? $meta['type']
        : $inferType($value);
    $note = is_string($meta['note'] ?? null) ? trim($meta['note']) : '';

    $text = $key . ' · ' . $type;
    if ($note !== '') {
        $text .= ' — ' . $note;
    }

    return $text;
};

/** Render a (flat or nested) payload node as tooltip-enabled JSON lines. */
$renderNode = static function (array $node, array $fields, int $depth) use (&$renderNode, $tooltip): array {
    $lines = [];
    $pad = str_repeat('  ', $depth);
    $isList = array_is_list($node);
    $entries = array_keys($node);
    $count = count($entries);

    foreach ($entries as $i => $key) {
        $value = $node[$key];
        $comma = $i === $count - 1 ? '' : ',';
        $keyHtml = $isList
            ? ''
            : '<span class="jk">"' . e((string) $key) . '"</span>: ';
        $tip = $isList ? '' : ' data-tip="' . e($tooltip((string) $key, $value, $fields)) . '"';

        if (is_array($value)) {
            $open = $isList ? '[' : '{';
            $close = $isList ? ']' : '}';
            $lines[] = '<div class="json-line"' . $tip . '><span class="jpad">' . $pad . '</span>'
                . $keyHtml . '<span class="jp">' . $open . '</span></div>';
            array_push($lines, ...$renderNode($value, $fields, $depth + 1));
            $lines[] = '<div class="json-line"><span class="jpad">' . $pad . '</span>'
                . '<span class="jp">' . $close . '</span>' . $comma . '</div>';
        } else {
            $encoded = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $lines[] = '<div class="json-line"' . $tip . '><span class="jpad">' . $pad . '</span>'
                . $keyHtml . '<span class="jv">' . e((string) $encoded) . '</span>' . $comma . '</div>';
        }
    }

    return $lines;
};
?>
<div class="page-head">
  <div>
    <h1>Event payload reference</h1>
    <p class="muted">
      The JSON your webhook endpoint receives for each subscription model.
      Values are redacted — hover any line for the field's type and description.
      This page is read-only; payloads are maintained in <code>docs/payloads.json</code>.
    </p>
  </div>
  <?php if ($updated !== null && $updated !== ''): ?>
    <div class="page-actions"><span class="muted small">Updated <?= e($updated) ?></span></div>
  <?php endif; ?>
</div>

<?php if ($loadError !== null): ?>
  <div class="banner banner-danger"><?= e($loadError) ?></div>
<?php endif; ?>

<div class="legend card">
  <span class="legend-title">Field types</span>
  <span class="type-chip t-string">string</span>
  <span class="type-chip t-int">int</span>
  <span class="type-chip t-float">float</span>
  <span class="type-chip t-datetime">datetime</span>
  <span class="type-chip t-null">null</span>
  <span class="muted small"><code>***</code> marks a redacted value.</span>
</div>

<?php if ($models !== []): ?>
  <?php foreach ($models as $model): ?>
    <?php
      $key = (string) ($model['key'] ?? '');
      $title = (string) ($model['title'] ?? $key);
      $description = (string) ($model['description'] ?? '');
      $fields = is_array($model['fields'] ?? null) ? $model['fields'] : [];
      $payload = is_array($model['payload'] ?? null) ? $model['payload'] : [];
      $isList = array_is_list($payload);
      $open = $isList ? '[' : '{';
      $close = $isList ? ']' : '}';
      $lines = $payload !== []
          ? array_merge(['<div class="json-line"><span class="jp">' . $open . '</span></div>'],
              $renderNode($payload, $fields, 1),
              ['<div class="json-line"><span class="jp">' . $close . '</span></div>'])
          : [];
    ?>
    <details class="card doc-card" open>
      <summary class="doc-head" title="Click to collapse or expand">
        <span class="chev" aria-hidden="true">&#9656;</span>
        <h2 class="doc-title"><code class="mono"><?= e($key) ?></code> — <?= e($title) ?></h2>
        <span class="badge badge-doc">model: <?= e($key) ?></span>
      </summary>
      <p class="muted doc-desc"><?= e($description) ?></p>
      <div class="json-block">
        <div class="json"><?php foreach ($lines as $line) { echo $line, "\n"; } ?></div>
      </div>
    </details>
  <?php endforeach; ?>
<?php elseif ($loadError === null): ?>
  <div class="card empty">
    <p class="muted">No payload documentation has been added yet.</p>
  </div>
<?php endif; ?>
