<?php
/**
 * Seite nicht gefunden
 */
defined('CMS') or exit;
?>
<div class="error-page blk-inner w-narrow">
  <p class="error-code">404</p>
  <h1>Diese Seite gibt es leider nicht.</h1>
  <p class="muted">Vielleicht hat sich die Adresse geändert, oder sie wurde falsch eingegeben.</p>
  <div class="btn-row align-center">
    <a class="btn btn-primary" href="<?= e(url('')) ?>">Zur Startseite</a>
    <a class="btn btn-outline" href="<?= e(url('suche')) ?>">Website durchsuchen</a>
  </div>
</div>
