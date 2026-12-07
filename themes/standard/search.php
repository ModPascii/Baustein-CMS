<?php
/**
 * Suche.
 * Verfügbar: $term, $results
 */
defined('CMS') or exit;
$pretty = setting('pretty_urls', '1') === '1';
?>
<header class="page-header">
  <div class="blk-inner w-wide">
    <h1>Suche</h1>
    <form class="search-form" action="<?= e($pretty ? url('suche') : base_path() . '/index.php') ?>" method="get" role="search">
      <?php if (!$pretty): ?><input type="hidden" name="r" value="suche"><?php endif; ?>
      <input type="search" name="q" value="<?= e($term) ?>" placeholder="Wonach suchst du?" aria-label="Suchbegriff" autofocus>
      <button class="btn btn-primary" type="submit">Suchen</button>
    </form>
  </div>
</header>
<div class="blk-inner w-wide archive">
  <?php if ($term !== ''): ?>
    <p class="muted result-count"><?= count($results) === 1 ? '1 Ergebnis' : count($results) . ' Ergebnisse' ?> für „<?= e($term) ?>“</p>
    <?php if ($results): ?>
      <?= post_cards_html($results, ['columns' => 2, 'image' => false]) ?>
    <?php else: ?>
      <p>Leider nichts gefunden. Versuche es mit einem anderen Begriff.</p>
    <?php endif; ?>
  <?php endif; ?>
</div>
