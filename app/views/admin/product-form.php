<?php
use GF\Core\Csrf;
use GF\Modules\Shop;
/** @var array $p @var string $attrsText @var array $variants @var array $categories @var array $linked @var array $images @var array $gallery */
$imgLabel = fn ($m) => $m['title'] ?: basename($m['path']);
?>
<p class="actions"><a href="/admin/prodotti">← Prodotti</a><?php if ($p['status'] === 'published'): ?> <a href="<?= e(Shop::url($p)) ?>" target="_blank" rel="noopener">Vedi il prodotto ↗</a><?php endif ?></p>
<form method="post" action="/admin/prodotti/<?= (int) $p['id'] ?>" class="form" enctype="multipart/form-data">
  <?= Csrf::field() ?>
  <div class="grid">
    <label class="field">Nome <input name="name" value="<?= e($p['name']) ?>" required></label>
    <label class="field">Slug <span class="hint mono">/prodotto/…/</span><input name="slug" value="<?= e($p['slug']) ?>" class="mono" pattern="[a-z0-9\-]*"></label>
    <label class="field">Stato
      <select name="status"><option value="draft">Bozza</option><option value="published"<?= $p['status'] === 'published' ? ' selected' : '' ?>>Pubblicato</option></select></label>
    <label class="field">Ordine <input name="sort" type="number" value="<?= (int) $p['sort'] ?>"></label>
  </div>
  <label class="field">Descrizione breve <span class="hint">(elenchi e anteprime)</span><textarea name="excerpt" rows="2" maxlength="1000"><?= e((string) $p['excerpt']) ?></textarea></label>
  <label class="field">Descrizione <textarea name="body" data-editor rows="10"><?= e((string) $p['body']) ?></textarea></label>

  <fieldset class="repeat">
    <legend>Prezzo</legend>
    <div class="grid">
      <label class="field">Prezzo (<?= e(Shop::currency()) ?>) <input name="price" value="<?= e(Shop::decimal((int) $p['price'])) ?>" inputmode="decimal" required placeholder="19,90"></label>
      <label class="field">Prezzo scontato <span class="hint">(vuoto = nessuno sconto)</span><input name="sale_price" value="<?= e(Shop::decimal($p['sale_price'] === null ? null : (int) $p['sale_price'])) ?>" inputmode="decimal"></label>
      <label class="field">Classe IVA
        <select name="tax_class"><?php foreach (Shop::TAX_CLASSES as $k => $v): ?><option value="<?= e($k) ?>"<?= $p['tax_class'] === $k ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach ?></select></label>
      <label class="field">SKU (codice) <input name="sku" value="<?= e((string) $p['sku']) ?>" class="mono" maxlength="64"></label>
    </div>
  </fieldset>

  <fieldset class="repeat">
    <legend>Magazzino e spedizione</legend>
    <label class="check"><input type="checkbox" name="manage_stock" value="1"<?= $p['manage_stock'] ? ' checked' : '' ?>> Gestisci le quantità in magazzino</label>
    <div class="grid">
      <label class="field">Quantità <input name="stock" type="number" value="<?= (int) $p['stock'] ?>"></label>
      <label class="field">Soglia «ultimi pezzi» <input name="low_stock" type="number" min="0" value="<?= (int) $p['low_stock'] ?>"></label>
      <label class="field">Peso (grammi) <input name="weight" type="number" min="0" value="<?= (int) $p['weight'] ?>"></label>
    </div>
    <label class="check"><input type="checkbox" name="backorders" value="1"<?= $p['backorders'] ? ' checked' : '' ?>> Ordinabile anche se esaurito</label>
    <p class="hint">Con le varianti la quantità si indica per ciascuna variante (vuoto = non gestita).</p>
  </fieldset>

  <fieldset class="repeat">
    <legend>Attributi e varianti</legend>
    <label class="field">Attributi <span class="hint">una riga per attributo, valori separati da «|». Es.: <code>Taglia: S | M | L</code></span>
      <textarea name="attributes" rows="3" class="mono"><?= e($attrsText) ?></textarea></label>
    <label class="check"><input type="checkbox" name="has_variants" value="1"<?= $p['has_variants'] ? ' checked' : '' ?>> Crea una variante per ogni combinazione degli attributi (massimo <?= Shop::MAX_VARIANTS ?>)</label>
    <?php if ($variants): ?>
    <table class="table table-compact">
      <thead><tr><th>Variante</th><th>Attiva</th><th>SKU</th><th>Prezzo</th><th>Scontato</th><th>Quantità</th></tr></thead>
      <tbody>
      <?php foreach ($variants as $v): $k = e($v['combo']); ?>
        <tr>
          <td><?= e($v['label']) ?></td>
          <td><input type="checkbox" name="variants[<?= $k ?>][enabled]" value="1" aria-label="Attiva <?= e($v['label']) ?>"<?= $v['enabled'] ? ' checked' : '' ?>></td>
          <td><input name="variants[<?= $k ?>][sku]" value="<?= e((string) $v['sku']) ?>" class="mono" maxlength="64" aria-label="SKU"></td>
          <td><input name="variants[<?= $k ?>][price]" value="<?= e(Shop::decimal($v['price'] === null ? null : (int) $v['price'])) ?>" inputmode="decimal" placeholder="come il prodotto" aria-label="Prezzo"></td>
          <td><input name="variants[<?= $k ?>][sale]" value="<?= e(Shop::decimal($v['sale_price'] === null ? null : (int) $v['sale_price'])) ?>" inputmode="decimal" aria-label="Prezzo scontato"></td>
          <td><input name="variants[<?= $k ?>][stock]" value="<?= $v['stock'] === null ? '' : (int) $v['stock'] ?>" type="number" placeholder="∞" aria-label="Quantità"></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
    <?php elseif ($p['has_variants']): ?><p class="hint">Salva per generare le varianti.</p><?php endif ?>
  </fieldset>

  <fieldset class="repeat">
    <legend>Immagini e categorie</legend>
    <label class="field">Immagine principale (dalla libreria Media)
      <select name="image_media_id"><option value="">— nessuna —</option>
        <?php foreach ($images as $m): ?><option value="<?= (int) $m['id'] ?>"<?= (int) $p['image_media_id'] === (int) $m['id'] ? ' selected' : '' ?>><?= e($imgLabel($m)) ?></option><?php endforeach ?>
      </select></label>
    <label class="field">Galleria <span class="hint">(Ctrl/Cmd + clic per sceglierne più di una)</span>
      <select name="gallery[]" multiple size="6">
        <?php foreach ($images as $m): ?><option value="<?= (int) $m['id'] ?>"<?= in_array((int) $m['id'], $gallery, true) ? ' selected' : '' ?>><?= e($imgLabel($m)) ?></option><?php endforeach ?>
      </select></label>
    <?php if ($categories): ?>
    <p class="field">Categorie</p>
    <div class="checks">
      <?php foreach ($categories as $c): ?><label class="check"><input type="checkbox" name="categories[]" value="<?= (int) $c['id'] ?>"<?= in_array((int) $c['id'], $linked, true) ? ' checked' : '' ?>> <?= e($c['name']) ?></label><?php endforeach ?>
    </div>
    <?php else: ?><p class="hint">Nessuna categoria: creale in <a href="/admin/prodotti/categorie">Categorie prodotto</a>.</p><?php endif ?>
    <label class="check"><input type="checkbox" name="featured" value="1"<?= $p['featured'] ? ' checked' : '' ?>> In evidenza</label>
  </fieldset>

  <fieldset class="repeat">
    <legend>Prodotto digitale</legend>
    <label class="check"><input type="checkbox" name="digital" value="1"<?= $p['digital'] ? ' checked' : '' ?>> Prodotto digitale (si scarica dopo il pagamento, nessuna spedizione)</label>
    <label class="field">File da consegnare <span class="hint">conservato fuori dalla cartella pubblica (<?= e(implode(', ', Shop::FILE_EXT)) ?>)</span><input type="file" name="file"></label>
    <?php if ($p['file_name']): ?><p>File attuale: <strong><?= e($p['file_name']) ?></strong> <label class="check"><input type="checkbox" name="remove_file" value="1"> Rimuovi</label></p><?php endif ?>
    <div class="grid">
      <label class="field">Scaricamenti consentiti <span class="hint">(0 = illimitati)</span><input name="download_limit" type="number" min="0" value="<?= (int) $p['download_limit'] ?>"></label>
      <label class="field">Validità del link (giorni, 0 = senza scadenza) <input name="download_days" type="number" min="0" value="<?= (int) $p['download_days'] ?>"></label>
    </div>
  </fieldset>
  <p><button class="btn btn-primary">Salva</button></p>
</form>
<form method="post" action="/admin/prodotti/<?= (int) $p['id'] ?>" data-confirm="Eliminare il prodotto <?= e($p['name']) ?>?">
  <?= Csrf::field() ?><input type="hidden" name="action" value="delete"><button class="btn btn-danger btn-small">Elimina prodotto</button>
</form>
