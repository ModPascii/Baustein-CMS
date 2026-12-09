<?php
/**
 * Grundgerüst jeder Seite: Kopfzeile, Inhalt, Fußzeile.
 * Verfügbar: $content (fertiges HTML des Inhalts-Templates)
 */
defined('CMS') or exit;
$searchUrl = url('suche');
?><!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php head(); ?>
</head>
<body class="<?= body_class() ?>">
<?php admin_bar(); ?>
<?php do_action('body_open'); ?>
<a class="skip-link" href="#inhalt">Zum Inhalt springen</a>

<header class="site-header">
  <div class="header-inner">
    <a class="site-brand" href="<?= e(url('')) ?>"><?= site_logo_html() ?></a>
    <nav class="main-nav" id="hauptmenue" aria-label="Hauptmenü">
      <?= nav_menu('main', 'menu') ?>
    </nav>
    <?php if (setting('show_search', '1') === '1'): ?>
      <a class="header-icon" href="<?= e($searchUrl) ?>" aria-label="Suche" title="Suche">
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
      </a>
    <?php endif; ?>
    <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="hauptmenue" aria-label="Menü öffnen">
      <span></span><span></span><span></span>
    </button>
  </div>
</header>

<main id="inhalt" class="site-main">
<?= $content ?>
</main>

<footer class="site-footer">
  <div class="footer-inner">
    <div class="footer-brand">
      <strong><?= e(site_name()) ?></strong>
      <?php if (site_tagline() !== ''): ?><span><?= e(site_tagline()) ?></span><?php endif; ?>
      <?= social_links_html() ?>
    </div>
    <nav class="footer-nav" aria-label="Fußzeile"><?= nav_menu('footer', 'menu') ?></nav>
  </div>
  <div class="footer-bottom"><?= e(footer_text()) ?></div>
</footer>
<?php footer_scripts(); ?>
</body>
</html>
