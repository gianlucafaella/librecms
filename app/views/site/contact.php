<?php /** @var array $page @var array $d @var array $site */ use GF\Core\View; $socials = json_data($site['socials'] ?? null); ?>
<?= View::partial('partials/page-hero', ['title' => 'Contatti', 'kicker' => 'Scrivimi', 'intro' => $d['intro'] ?? null]) ?>
<section class="wrap section-tight">
  <div class="contact-grid">
    <a class="contact-card big reveal" href="mailto:<?= e($site['email'] ?? '') ?>">
      <span class="mono">E-mail</span>
      <strong><?= e($site['email'] ?? '') ?></strong>
      <span class="card-arrow" aria-hidden="true">↗</span>
    </a>
    <?php if (!empty($site['telegram'])): ?>
    <a class="contact-card reveal" href="https://t.me/<?= e($site['telegram']) ?>" rel="noopener" target="_blank">
      <span class="mono">Telegram</span><strong>@<?= e($site['telegram']) ?></strong><span class="card-arrow" aria-hidden="true">↗</span>
    </a>
    <?php endif ?>
    <?php foreach ($socials as $s): if ($s['label'] === 'Telegram') continue; ?>
    <a class="contact-card reveal" href="<?= e(safe_url($s['url'])) ?>" rel="me noopener" target="_blank">
      <span class="mono">Social</span><strong><?= e($s['label']) ?></strong><span class="card-arrow" aria-hidden="true">↗</span>
    </a>
    <?php endforeach ?>
  </div>
  <?php if (!empty($site['email_note'])): ?>
  <p class="muted note reveal"><?= e($site['email_note']) ?><?php if (!empty($site['email_note_url'])): ?> <a href="<?= e(safe_url($site['email_note_url'])) ?>" rel="noopener" target="_blank">Scopri di più</a>.<?php endif ?></p>
  <?php endif ?>
</section>
