<?php
use GF\Core\Csrf;
/** @var array $p @var string $form @var bool $system @var bool $hasBody @var array $errors @var array $sections @var bool $deletable @var ?array $builder */
$builder ??= null;
$id = (int) $p['id'];
?>
<?php if ($errors): ?><div class="alert error" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach ?></ul></div><?php endif ?>
<p class="actions">
  <a href="/admin/pagine">← Pagine</a>
  <a href="/admin/pagine/<?= $id ?>/anteprima" target="_blank" rel="noopener">Anteprima ↗</a>
</p>
<form method="post" action="/admin/pagine/<?= $id ?>" class="editor-layout">
  <?= Csrf::field() ?>
  <div class="editor-main">
    <label class="field">Titolo <input name="title" value="<?= e($p['title']) ?>" required class="input-big"></label>
    <label class="field">Slug
      <?php if ($system): ?>
      <input value="<?= e($p['slug']) ?>" class="mono" disabled><span class="hint">Pagina di sistema: lo slug non è modificabile.</span>
      <?php else: ?>
      <input name="slug" value="<?= e($p['slug']) ?>" class="mono" pattern="[a-z0-9\-]*">
      <?php endif ?>
    </label>
    <?php if ($builder): ?>
    <fieldset class="mode-switch" data-mode-switch><legend>Modalità di modifica</legend>
      <label class="check"><input type="radio" name="mode" value="classic"<?= $builder['mode'] !== 'builder' ? ' checked' : '' ?>> Editor classico (testo)</label>
      <label class="check"><input type="radio" name="mode" value="builder"<?= $builder['mode'] === 'builder' ? ' checked' : '' ?>> Builder visuale (sezioni e componenti)</label>
      <p class="hint">Il contenuto dell’altra modalità resta salvato: puoi tornare indietro quando vuoi.</p>
    </fieldset>
    <?php endif ?>
    <?php if ($hasBody): ?>
    <div data-mode-panel="classic">
    <label class="field">Contenuto <textarea name="body" data-editor rows="18"><?= e((string) $p['body']) ?></textarea></label>
    </div>
    <?php endif ?>
    <?php if ($builder): ?>
    <div data-mode-panel="builder" class="builder" data-builder data-preview="/admin/pagine/<?= (int) $p['id'] ?>/anteprima-builder">
      <link rel="stylesheet" href="<?= e(asset('css/builder.css')) ?>">
      <textarea name="builder" hidden data-builder-json><?= e($builder['json']) ?></textarea>
      <script type="application/json" data-builder-schema><?= $builder['schema'] ?></script>
      <noscript><p class="alert error">Il builder richiede JavaScript attivo.</p></noscript>
    </div>
    <?php endif ?>
    <?php if ($form !== ''): ?>
    <div class="grid structured"><?= $form ?></div>
    <?php endif ?>

    <?php if (!empty($sections)): ?>
    <fieldset class="repeat home-sections"><legend>Sezioni della homepage</legend>
      <p class="hint">Spunta le sezioni da mostrare e scegli l'ordine (numero più basso = più in alto). Le sezioni senza contenuto non compaiono.</p>
      <?php foreach ($sections as $i => $s): ?>
      <div class="home-section-row">
        <label class="check"><input type="checkbox" name="sections[<?= e($s['key']) ?>][on]" value="1"<?= $s['on'] ? ' checked' : '' ?>> <?= e(GF\Modules\HomeSections::ALL[$s['key']]) ?></label>
        <label class="field">Ordine <input type="number" name="sections[<?= e($s['key']) ?>][order]" value="<?= ($i + 1) * 10 ?>" min="0" max="999" step="1"></label>
      </div>
      <?php endforeach ?>
    </fieldset>
    <?php endif ?>

    <fieldset class="repeat"><legend>SEO</legend>
      <label class="field">Titolo SEO <input name="seo_title" value="<?= e((string) $p['seo_title']) ?>" data-count="60" placeholder="<?= e($p['title']) ?>"></label>
      <label class="field">Meta description <textarea name="seo_description" rows="2" data-count="160"><?= e((string) $p['seo_description']) ?></textarea></label>
      <label class="field">Canonical <input name="canonical" value="<?= e((string) $p['canonical']) ?>"></label>
      <label class="check"><input type="checkbox" name="noindex" value="1"<?= $p['noindex'] ? ' checked' : '' ?>> Escludi dai motori di ricerca (noindex)</label>
    </fieldset>
  </div>
  <aside class="editor-side">
    <section class="panel">
      <h2>Pubblicazione</h2>
      <?php if ($p['slug'] === 'home'): ?>
      <p class="small muted">La home è sempre pubblicata.</p>
      <?php else: ?>
      <label class="field">Stato
        <select name="status">
          <option value="draft"<?= $p['status'] === 'draft' ? ' selected' : '' ?>>Bozza</option>
          <option value="published"<?= $p['status'] === 'published' ? ' selected' : '' ?>>Pubblicata</option>
        </select>
      </label>
      <?php endif ?>
      <label class="check"><input type="checkbox" name="in_menu" value="1"<?= $p['in_menu'] ? ' checked' : '' ?>> Mostra nel menu</label>
      <label class="field">Ordine <input type="number" name="sort" value="<?= (int) $p['sort'] ?>"></label>
      <button class="btn btn-primary full">Salva</button>
    </section>
  </aside>
</form>
<?php if ($deletable): ?>
<form method="post" action="/admin/pagine/<?= $id ?>" class="actions" data-confirm="Eliminare definitivamente questa pagina?">
  <?= Csrf::field() ?><input type="hidden" name="delete" value="1"><button class="btn btn-small btn-danger">Elimina pagina</button>
</form>
<?php endif ?>
