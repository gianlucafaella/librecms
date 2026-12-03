<?php
use GF\Core\Csrf;
use GF\Core\Auth;
use GF\Modules\Authors;
use GF\Modules\Footnotes;
/** @var string $type @var array $info @var array $e @var array $d @var string $tags @var array $media @var array $revisions @var array $errors @var array $authors @var array $entryAuthors @var array $categories @var array $entryCategories @var ?string $audioTax @var array $audioTerms @var array $entryAudioTerms */
$isAuthor = Auth::isAuthor();
$id = $e['id'] ? (int) $e['id'] : null;
$action = $id ? "/admin/contenuti/$type/$id" : "/admin/contenuti/$type/nuovo";
$dt = date('Y-m-d\TH:i', strtotime((string) $e['published_at']) ?: time());
$hasProject = in_array($type, ['portfolio', 'project'], true);
?>
<?php if ($errors): ?><div class="alert error" role="alert"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach ?></ul></div><?php endif ?>
<p class="actions">
  <a href="/admin/contenuti/<?= e($type) ?>">← <?= e($info['plural']) ?></a>
  <?php if ($id): ?>
  <a href="/admin/anteprima/<?= e($type) ?>/<?= $id ?>" target="_blank" rel="noopener">Anteprima ↗</a>
  <?php endif ?>
</p>
<form method="post" action="<?= e($action) ?>" class="editor-layout" id="entry-form">
  <?= Csrf::field() ?>
  <div class="editor-main">
    <label class="field">Titolo <input name="title" value="<?= e($e['title']) ?>" required data-slug-source class="input-big"></label>
    <label class="field">Slug <span class="hint mono">/<?= e($info['base']) ?>/…/</span>
      <input name="slug" value="<?= e($e['slug']) ?>" data-slug pattern="[a-z0-9\-]*" class="mono"<?= $id ? ' data-locked' : '' ?>>
    </label>
    <label class="field">Riassunto <textarea name="excerpt" rows="2"><?= e((string) $e['excerpt']) ?></textarea></label>
    <label class="field">Contenuto <textarea name="body" data-editor<?= module('footnotes') ? ' data-footnotes' : '' ?><?= module('embeds') ? ' data-embeds' : '' ?> rows="18"><?= e((string) $e['body']) ?></textarea></label>

    <?php if (($type === 'podcast' && module('podcast')) || ($type === 'song' && module('music'))): $isSong = $type === 'song'; ?>
    <fieldset class="repeat"><legend><?= $isSong ? 'Brano' : 'Episodio' ?></legend>
      <div class="grid">
        <label class="field full">Audio <span class="hint">file .mp3/.m4a/.ogg caricato in Media (scegli dall’elenco) o URL https</span>
          <input name="data_audio" value="<?= e((string) ($d['audio'] ?? '')) ?>" list="audio-files" placeholder="/media/uploads/…/episodio.mp3"></label>
        <datalist id="audio-files"><?php foreach ($audioFiles as $a): ?><option value="/media/<?= e($a['path']) ?>"><?= e($a['title']) ?></option><?php endforeach ?></datalist>
        <label class="field">Durata <input name="data_duration" value="<?= e((string) ($d['duration'] ?? '')) ?>" placeholder="hh:mm:ss"></label>
        <?php if (!$isSong): ?>
        <label class="field">Numero episodio <input name="data_episode" type="number" min="1" value="<?= e((string) ($d['episode'] ?? '')) ?>"></label>
        <label class="field">Stagione <input name="data_season" type="number" min="1" value="<?= e((string) ($d['season'] ?? '')) ?>"></label>
        <?php endif ?>
        <label class="check"><input type="checkbox" name="data_explicit" value="1"<?= !empty($d['explicit']) ? ' checked' : '' ?>> Contenuto esplicito</label>
      </div>
      <?php if (!$isSong): ?><p class="hint">Feed per Apple Podcasts, Spotify e altre app: <a href="/<?= e($info['base']) ?>/feed.xml" target="_blank" rel="noopener">/<?= e($info['base']) ?>/feed.xml ↗</a></p><?php endif ?>
    </fieldset>
    <?php endif ?>

    <?php if (module('footnotes')):
      $refs = (array) ($d['refs'] ?? []);
      $noteText = array_column((array) ($d['notes'] ?? []), null, 'id');
      $order = Footnotes::order((string) $e['body']);
      $refOptions = function (?string $sel) use ($refs): string {
          $o = '<option value="">— nessuna fonte —</option>';
          foreach ($refs as $r) {
              $o .= '<option value="' . e($r['id']) . '"' . ($sel === $r['id'] ? ' selected' : '') . '>' . e(Footnotes::shortCitation($r) . ' — ' . mb_strimwidth((string) ($r['title'] ?? ''), 0, 50, '…')) . '</option>';
          }
          return $o;
      }; ?>
    <fieldset class="repeat"><legend>Note</legend>
      <p class="hint">Inserisci una nota nel testo con il pulsante «Nota» dell’editor, poi scrivine qui il testo. Le note sono numerate nell’ordine in cui compaiono; se scegli una fonte senza testo, la nota mostra la citazione breve (Autore Anno).</p>
      <div data-notes-list>
        <?php foreach ($order as $i => $nid): $n = $noteText[$nid] ?? []; ?>
        <div class="note-row">
          <label class="field">Nota <?= $i + 1 ?> <textarea name="notes[<?= e($nid) ?>][text]" rows="2"><?= e((string) ($n['text'] ?? '')) ?></textarea></label>
          <label class="field">Fonte <select name="notes[<?= e($nid) ?>][ref]"><?= $refOptions($n['ref'] ?? null) ?></select></label>
        </div>
        <?php endforeach ?>
      </div>
      <template data-note-template>
        <div class="note-row">
          <label class="field">Nuova nota <textarea name="notes[__ID__][text]" rows="2"></textarea></label>
          <label class="field">Fonte <select name="notes[__ID__][ref]"><?= $refOptions(null) ?></select></label>
        </div>
      </template>
    </fieldset>

    <fieldset class="repeat"><legend>Bibliografia (Chicago, autore-data)</legend>
      <p class="hint">Autori nel formato «Cognome, Nome; Cognome, Nome». In pubblicazione le voci seguono l’ordine di prima citazione nelle note, poi l’ordine indicato.</p>
      <?php foreach ([...$refs, ...array_fill(0, 3, [])] as $i => $r): $p = "refs[$i]"; $v = fn ($k) => e((string) ($r[$k] ?? '')); ?>
      <details class="ref-row"<?= $r ? '' : ($i === count($refs) ? ' open' : '') ?>>
        <summary><?= $r ? e(Footnotes::shortCitation($r)) . ' — ' . $v('title') : 'Nuova voce' ?></summary>
        <input type="hidden" name="<?= $p ?>[id]" value="<?= $v('id') ?>">
        <div class="grid">
          <label class="field">Tipo <select name="<?= $p ?>[kind]"><?php foreach (Footnotes::KINDS as $k => $l): ?><option value="<?= $k ?>"<?= ($r['kind'] ?? 'book') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select></label>
          <label class="field">Autori <input name="<?= $p ?>[authors]" value="<?= $v('authors') ?>" placeholder="Cognome, Nome; …"></label>
          <label class="field">Anno <input name="<?= $p ?>[year]" value="<?= $v('year') ?>" inputmode="numeric"></label>
          <label class="field">Titolo <input name="<?= $p ?>[title]" value="<?= $v('title') ?>"></label>
          <label class="field">Rivista / volume / sito <input name="<?= $p ?>[container]" value="<?= $v('container') ?>"></label>
          <label class="field">Curatori <input name="<?= $p ?>[editors]" value="<?= $v('editors') ?>"></label>
          <label class="field">Editore <input name="<?= $p ?>[publisher]" value="<?= $v('publisher') ?>"></label>
          <label class="field">Luogo <input name="<?= $p ?>[place]" value="<?= $v('place') ?>"></label>
          <label class="field">Volume <input name="<?= $p ?>[volume]" value="<?= $v('volume') ?>"></label>
          <label class="field">Numero <input name="<?= $p ?>[issue]" value="<?= $v('issue') ?>"></label>
          <label class="field">Pagine <input name="<?= $p ?>[pages]" value="<?= $v('pages') ?>"></label>
          <label class="field">URL <input name="<?= $p ?>[url]" type="url" value="<?= $v('url') ?>" placeholder="https://"></label>
          <label class="field">Consultato il <input name="<?= $p ?>[accessed]" type="date" value="<?= $v('accessed') ?>"></label>
          <label class="field">Altro (DOI, edizione…) <input name="<?= $p ?>[extra]" value="<?= $v('extra') ?>"></label>
          <label class="field">Ordine <input name="<?= $p ?>[sort]" type="number" value="<?= $i ?>"></label>
          <?php if ($r): ?><label class="check"><input type="checkbox" name="<?= $p ?>[delete]" value="1"> Elimina voce</label><?php endif ?>
        </div>
      </details>
      <?php endforeach ?>
    </fieldset>
    <?php endif ?>

    <?php if ($hasProject): ?>
    <fieldset class="repeat"><legend>Dettagli progetto</legend>
      <div class="grid">
        <label class="field">Cliente <input name="data_client" value="<?= e((string) ($d['client'] ?? '')) ?>"></label>
        <label class="field">Anno <input name="data_year" value="<?= e((string) ($d['year'] ?? '')) ?>" inputmode="numeric"></label>
        <label class="field">Stack (separato da virgole) <input name="data_stack" value="<?= e(implode(', ', (array) ($d['stack'] ?? []))) ?>"></label>
        <label class="field">Link <input name="data_url" type="url" value="<?= e((string) ($d['url'] ?? '')) ?>" placeholder="https://"></label>
      </div>
    </fieldset>
    <?php endif ?>

    <fieldset class="repeat"><legend>SEO</legend>
      <label class="field">Titolo SEO <input name="seo_title" value="<?= e((string) $e['seo_title']) ?>" data-count="60" placeholder="<?= e($e['title']) ?>"></label>
      <label class="field">Meta description <textarea name="seo_description" rows="2" data-count="160"><?= e((string) $e['seo_description']) ?></textarea></label>
      <label class="field">Canonical <input name="canonical" value="<?= e((string) $e['canonical']) ?>" placeholder="Lascia vuoto per l’URL del contenuto"></label>
      <label class="check"><input type="checkbox" name="noindex" value="1"<?= $e['noindex'] ? ' checked' : '' ?>> Escludi dai motori di ricerca (noindex)</label>
    </fieldset>
  </div>

  <aside class="editor-side">
    <section class="panel">
      <h2>Pubblicazione</h2>
      <label class="field">Stato
        <select name="status">
          <option value="draft"<?= $e['status'] === 'draft' ? ' selected' : '' ?>>Bozza</option>
          <?php if (module('authors')): ?><option value="review"<?= $e['status'] === 'review' ? ' selected' : '' ?>>In revisione</option><?php endif ?>
          <?php if (!$isAuthor): ?><option value="published"<?= $e['status'] === 'published' ? ' selected' : '' ?>>Pubblicato</option><?php endif ?>
        </select>
      </label>
      <label class="field">Data <input type="datetime-local" name="published_at" value="<?= e($dt) ?>"><span class="hint">Una data futura programma la pubblicazione.</span></label>
      <label class="check"><input type="checkbox" name="featured" value="1"<?= $e['featured'] ? ' checked' : '' ?>> In evidenza</label>
      <label class="field">Ordine <input type="number" name="sort" value="<?= (int) $e['sort'] ?>"></label>
      <button class="btn btn-primary full">Salva</button>
    </section>

    <section class="panel">
      <h2>Copertina</h2>
      <label class="field"><span class="sr-only">Immagine di copertina</span>
        <select name="cover_media_id" data-cover-select>
          <option value="0">— Nessuna —</option>
          <?php foreach ($media as $m): ?>
          <option value="<?= (int) $m['id'] ?>" data-src="/media/<?= e($m['path']) ?>"<?= (int) $e['cover_media_id'] === (int) $m['id'] ? ' selected' : '' ?>><?= e(basename($m['path'])) ?></option>
          <?php endforeach ?>
        </select>
      </label>
      <img class="cover-preview" alt="" data-cover-preview hidden>
      <p class="small"><a href="/admin/media" target="_blank" rel="noopener">Carica nuovi media ↗</a></p>
    </section>

    <?php if (module('authors')): ?>
    <section class="panel">
      <h2>Autori</h2>
      <?php if ($isAuthor): ?><p class="hint">Sei incluso automaticamente come autore. Aggiungi eventuali coautori.</p><?php endif ?>
      <?php for ($i = 0; $i < Authors::MAX_PER_ENTRY; $i++): $sel = (int) ($entryAuthors[$i] ?? 0); ?>
      <label class="field"><span class="sr-only">Autore <?= $i + 1 ?></span>
        <select name="authors[]">
          <option value="">— <?= $i === 0 ? 'Autore principale' : 'Coautore ' . $i ?> —</option>
          <?php foreach ($authors as $a): ?><option value="<?= (int) $a['id'] ?>"<?= $sel === (int) $a['id'] ? ' selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach ?>
        </select>
      </label>
      <?php endfor ?>
      <?php if (!$isAuthor): ?><p class="small"><a href="/admin/autori" target="_blank" rel="noopener">Gestisci profili ↗</a></p><?php endif ?>
    </section>
    <?php endif ?>

    <?php if ($audioTax): $t = \GF\Modules\Audio::TAX[$audioTax]; ?>
    <section class="panel">
      <h2><?= e($t['plural']) ?></h2>
      <input type="hidden" name="audio_terms_sent" value="1">
      <?php foreach ($audioTerms as $c): ?>
      <label class="check"><input type="<?= $audioTax === 'series' ? 'radio' : 'checkbox' ?>" name="audio_terms[]" value="<?= (int) $c['id'] ?>"<?= in_array((int) $c['id'], $entryAudioTerms, true) ? ' checked' : '' ?>> <?= e($c['name']) ?></label>
      <?php endforeach ?>
      <?php if ($audioTax === 'series'): ?><label class="check"><input type="radio" name="audio_terms[]" value="0"<?= $entryAudioTerms ? '' : ' checked' ?>> Nessuna serie</label><?php endif ?>
      <?php if (!$audioTerms): ?><p class="hint">Nessuna voce.</p><?php endif ?>
      <?php if (!$isAuthor): ?><p class="small"><a href="/admin/<?= e($t['admin']) ?>" target="_blank" rel="noopener">Gestisci <?= e(mb_strtolower($t['plural'])) ?> ↗</a></p><?php endif ?>
    </section>
    <?php endif ?>

    <?php if ($categories): ?>
    <section class="panel">
      <h2>Categorie</h2>
      <input type="hidden" name="categories_sent" value="1">
      <?php foreach ($categories as $c): ?>
      <label class="check<?= $c['depth'] ? ' is-sub' : '' ?>"><input type="checkbox" name="categories[]" value="<?= (int) $c['id'] ?>"<?= in_array((int) $c['id'], $entryCategories, true) ? ' checked' : '' ?>> <?= e($c['name']) ?></label>
      <?php endforeach ?>
      <p class="small"><a href="/admin/categorie" target="_blank" rel="noopener">Gestisci categorie ↗</a></p>
    </section>
    <?php elseif ($type === 'post' && module('homesections')): ?>
    <section class="panel">
      <h2>Categorie</h2>
      <p class="hint">Nessuna categoria. <a href="/admin/categorie" target="_blank" rel="noopener">Creane una ↗</a></p>
    </section>
    <?php endif ?>

    <?php if ($type === 'post'): ?>
    <section class="panel">
      <h2>Tag</h2>
      <label class="field"><span class="sr-only">Tag</span><input name="tags" value="<?= e($tags) ?>" placeholder="es. sicurezza, php"></label>
      <p class="hint">Separati da virgole.</p>
    </section>
    <?php endif ?>
  </aside>
</form>

<?php if ($id): ?>
<div class="cols">
  <section class="panel">
    <h2>Revisioni</h2>
    <?php if (!$revisions): ?><p class="muted small">Nessuna revisione precedente.</p><?php else: ?>
    <ul class="plain">
      <?php foreach ($revisions as $r): ?>
      <li class="rev">
        <span class="small"><?= e(date('d/m/Y H:i', strtotime($r['created_at']))) ?> · <?= e($r['display_name'] ?? '—') ?></span>
        <form method="post" action="/admin/contenuti/<?= e($type) ?>/<?= $id ?>/ripristina" data-confirm="Ripristinare questa revisione? Lo stato attuale verrà salvato come nuova revisione.">
          <?= Csrf::field() ?><input type="hidden" name="revision" value="<?= (int) $r['id'] ?>">
          <button class="linkish small">Ripristina</button>
        </form>
      </li>
      <?php endforeach ?>
    </ul>
    <?php endif ?>
  </section>
  <section class="panel danger-zone">
    <h2>Elimina</h2>
    <p class="small muted">L’eliminazione è definitiva. Se il contenuto era pubblicato, il suo URL risponderà 410 (rimosso).</p>
    <form method="post" action="/admin/contenuti/<?= e($type) ?>/<?= $id ?>/elimina" data-confirm="Eliminare definitivamente “<?= e($e['title']) ?>”?">
      <?= Csrf::field() ?><button class="btn btn-danger">Elimina contenuto</button>
    </form>
  </section>
</div>
<?php endif ?>
