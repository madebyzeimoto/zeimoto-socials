<?php
// ==========================================================
// Snippets :: Components :: Socials
// ==========================================================
//
// Renders resolved social profile links and icons.
//
// ==========================================================

declare(strict_types=1);

$socials = $kirby->collection("socials");
$title = $site->socialsTitle();
$intro = $site->socialsIntro();
?>

<?php if ($socials->isNotEmpty()): ?>
  <div class="mds-socials">
    <div class="mds-socials-box">
      <?php if ($title->isNotEmpty() || $intro->isNotEmpty()): ?>
        <div class="mds-socials-column">
          <?php if ($title->isNotEmpty()): ?>
            <h3 class="mds-socials-title"><?= $title->kirbytextinline() ?></h3>
          <?php endif; ?>
          <?php if ($intro->isNotEmpty()): ?>
            <p class="mds-socials-intro"><?= $intro->kirbytextinline() ?></p>
          <?php endif; ?>
        </div>
      <?php endif; ?>
      <ul class="mds-socials-list">
        <?php foreach ($socials as $social): ?>
          <li class="mds-socials-item">
            <a
              class="mds-socials-button"
              href="<?= html($social->url()) ?>"
              target="_blank"
              rel="noopener"
              title="<?= html(t("zeimoto-socials-follow-us") . " " . $social->name()) ?>"
            >
              <?php if ($social->icon()): ?>
                <i class="mds-icon" aria-hidden="true"><?= $social->icon() ?></i>
              <?php endif; ?>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
<?php endif; ?>
