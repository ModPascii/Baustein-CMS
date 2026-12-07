<?php
/**
 * Blog-Übersicht, auch für Kategorien und Schlagwörter.
 * Verfügbar: $posts, $page, $pages, $pagination, $heading, $description (optional), $term (optional)
 */
defined('CMS') or exit;
$isTerm = !empty($term);
?>
<header class="page-header">
  <div class="blk-inner w-wide">
    <?php if ($isTerm): ?><a class="back-link" href="<?= e(url('blog')) ?>">← Alle Beiträge</a><?php endif; ?>
    <h1><?= e($heading) ?></h1>
    <?php if (!empty($description)): ?>
      <p class="lead"><?= e($description) ?></p>
    <?php elseif (!$isTerm && site_tagline() !== '' && $heading !== 'Blog'): ?>
      <p class="lead"><?= e(site_tagline()) ?></p>
    <?php endif; ?>
  </div>
</header>
<div class="blk-inner w-wide archive">
  <?php if ($posts): ?>
    <?= post_cards_html($posts, ['columns' => 3]) ?>
  <?php else: ?>
    <p class="muted"><?= $isTerm ? 'Hier gibt es noch keine Beiträge.' : 'Hier erscheinen bald die ersten Beiträge.' ?></p>
  <?php endif; ?>
  <?= $pagination ?>
</div>
