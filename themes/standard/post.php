<?php
/**
 * Einzelner Blog-Beitrag.
 * Verfügbar: $post, $blocks_html, $author, $is_preview
 */
defined('CMS') or exit;
$date = $post['published_at'] ?: $post['created_at'];
$cat = !empty($post['id']) ? post_primary_category((int) $post['id']) : null;
?>
<?php if (!empty($is_preview)): ?>
  <div class="preview-note">Vorschau – dieser Beitrag ist noch nicht veröffentlicht.</div>
<?php endif; ?>
<article class="post">
  <header class="post-header blk-inner w-narrow">
    <a class="back-link" href="<?= e(url('blog')) ?>">← Blog</a>
    <h1><?= e($post['title']) ?></h1>
    <div class="post-meta">
      <time datetime="<?= e(date('c', strtotime($date))) ?>"><?= e(format_date($date)) ?></time>
      <?php if ($author !== ''): ?><span>von <?= e($author) ?></span><?php endif; ?>
      <?php if ($cat): ?><span>in <a href="<?= e(term_url($cat)) ?>"><?= e($cat['name']) ?></a></span><?php endif; ?>
    </div>
  </header>
  <?php if ($post['featured_image'] !== ''): ?>
    <figure class="post-image blk-inner w-wide">
      <?= responsive_img((string) $post['featured_image'], '', '(max-width: 1140px) 100vw, 1100px', '', false) ?>
    </figure>
  <?php endif; ?>
  <div class="entry-content">
    <?= $blocks_html ?>
  </div>
  <footer class="post-footer blk-inner w-narrow">
    <?php if (!empty($post['id'])): ?><?= post_terms_html($post) ?><?php endif; ?>
    <a class="btn btn-outline" href="<?= e(url('blog')) ?>">← Alle Beiträge</a>
  </footer>
</article>
