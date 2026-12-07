<?php
/**
 * Einzelne Seite.
 * Verfügbar: $post, $blocks_html, $is_preview, $breadcrumbs (übergeordnete Seiten)
 */
defined('CMS') or exit;
$crumbs = $breadcrumbs ?? [];
?>
<?php if (!empty($is_preview)): ?>
  <div class="preview-note">Vorschau – diese Seite ist noch nicht veröffentlicht.</div>
<?php endif; ?>
<?php if ($post['template'] !== 'full'): ?>
  <header class="page-header">
    <div class="blk-inner w-narrow">
      <?php if ($crumbs): ?>
        <nav class="breadcrumbs" aria-label="Brotkrumen">
          <a href="<?= e(url('')) ?>">Start</a>
          <?php foreach ($crumbs as $c): ?>
            <span aria-hidden="true">›</span>
            <?php if ($c['status'] === 'published'): ?><a href="<?= e(url(page_path($c))) ?>"><?= e($c['title']) ?></a><?php else: ?><span><?= e($c['title']) ?></span><?php endif; ?>
          <?php endforeach; ?>
        </nav>
      <?php endif; ?>
      <h1><?= e($post['title']) ?></h1>
    </div>
  </header>
<?php endif; ?>
<div class="entry-content">
  <?= $blocks_html ?>
</div>
