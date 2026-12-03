<?php
use GF\Core\Csrf;
/** @var array $rows @var bool $custom @var array $suggestions @var array $categories @var array $mainItems @var array $errors */
$rows = [...$rows, ...array_fill(0, 4, ['label' => '', 'url' => '', 'sub' => false])];
?>
<?php if ($errors): ?><div class="alert error" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach ?></ul></div><?php endif ?>
<p class="hint">Le voci compaiono nell’ordine dei numeri. Spunta «Sottovoce» per metterla nella tendina della voce principale che la precede; una voce principale con sottovoci può restare senza indirizzo (es. «Argomenti.»). Per togliere una voce svuota etichetta e indirizzo. Restano sempre 4 righe vuote per aggiungerne.</p>
<?php if (!$custom): ?><p class="hint">Ora il menu mostra le pagine con «Nel menu»: salvando, il menu diventa quello di questa tabella.</p><?php endif ?>
<form method="post" action="/admin/menu">
  <?= Csrf::field() ?>
  <table class="table compact menu-editor">
    <thead><tr><th>Ordine</th><th>Etichetta</th><th>Indirizzo</th><th>Sottovoce</th><?php if (module('homesections')): ?><th>Tutte le categorie</th><?php endif ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $i => $r): ?>
      <tr>
        <td><input type="number" name="m[<?= $i ?>][sort]" value="<?= ($r['label'] ?? '') !== '' || ($r['url'] ?? '') !== '' ? ($i + 1) * 10 : (count($rows) + $i) * 10 ?>" min="0" max="9999" class="menu-sort" aria-label="Ordine"></td>
        <td><input name="m[<?= $i ?>][label]" value="<?= e((string) ($r['label'] ?? '')) ?>" maxlength="60" aria-label="Etichetta"></td>
        <td><input name="m[<?= $i ?>][url]" value="<?= e((string) ($r['url'] ?? '')) ?>" maxlength="300" list="menu-urls" class="mono" placeholder="/pagina/ o https://…" aria-label="Indirizzo"></td>
        <td><label><input type="checkbox" name="m[<?= $i ?>][sub]" value="1"<?= !empty($r['sub']) ? ' checked' : '' ?>> <span class="sr-only">Sottovoce</span></label></td>
        <?php if (module('homesections')): ?><td><label><input type="checkbox" name="m[<?= $i ?>][auto]" value="1"<?= !empty($r['auto']) ? ' checked' : '' ?>> <span class="sr-only">Tendina con tutte le categorie</span></label></td><?php endif ?>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <datalist id="menu-urls">
    <?php foreach ($suggestions as $url => $label): ?><option value="<?= e($url) ?>"><?= e($label) ?></option><?php endforeach ?>
  </datalist>
  <div class="actions">
    <button class="btn btn-primary">Salva il menu</button>
  </div>
</form>
<?php if (module('homesections')): ?>
<h2>Aggiungi una categoria</h2>
<p class="hint">«Tutte le categorie» (colonna della tabella, su una voce principale come «Argomenti.») mostra in tendina tutte le categorie, con le sottocategorie rientrate: quelle nuove compaiono da sole. In alternativa aggiungine una qui.</p>
<?php if (!$categories): ?><p class="muted">Nessuna categoria: creale in <a href="/admin/categorie">Categorie</a>.</p><?php else: ?>
<form method="post" action="/admin/menu" class="actions">
  <?= Csrf::field() ?>
  <label class="field">Categoria
    <select name="add_category" required>
      <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"><?= $c['depth'] ? '— ' : '' ?><?= e($c['name']) ?></option><?php endforeach ?>
    </select>
  </label>
  <label class="field">Dove
    <select name="position">
      <option value="main">Come voce principale (con le sue sottocategorie)</option>
      <?php foreach ($mainItems as $i => $label): ?><option value="<?= (int) $i ?>">Come sottovoce di «<?= e($label) ?>»</option><?php endforeach ?>
    </select>
  </label>
  <button class="btn btn-small">Aggiungi al menu</button>
</form>
<?php endif ?>
<?php endif ?>
<?php if ($custom): ?>
<form method="post" action="/admin/menu" class="actions" data-confirm="Tornare al menu generato dalle pagine con «Nel menu»?">
  <?= Csrf::field() ?><input type="hidden" name="reset" value="1"><button class="btn btn-small">Ripristina dalle pagine</button>
</form>
<?php endif ?>
