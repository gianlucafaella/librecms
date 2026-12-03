// Editor visuale Tiptap per il CMS. Sostituisce ogni <textarea data-editor> mantenendola sincronizzata
// (il form invia HTML; il server lo sanifica comunque con HtmlCleaner).
import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import { Node } from '@tiptap/core';

// Modulo footnotes: segnaposto di nota <sup data-note="ID"></sup> (numero mostrato via CSS, testo nel form).
const Footnote = Node.create({
  name: 'footnote',
  group: 'inline',
  inline: true,
  atom: true,
  selectable: true,
  addAttributes() {
    return { id: { default: null, parseHTML: (el) => el.getAttribute('data-note'), renderHTML: (a) => ({ 'data-note': a.id }) } };
  },
  parseHTML() { return [{ tag: 'sup[data-note]' }]; },
  renderHTML({ HTMLAttributes }) { return ['sup', HTMLAttributes]; },
});

// Modulo embeds: <figure data-embed="URL o provider:id"></figure>; il server normalizza e rende il lettore.
const Embed = Node.create({
  name: 'embed',
  group: 'block',
  atom: true,
  selectable: true,
  draggable: true,
  addAttributes() {
    return { src: { default: null, parseHTML: (el) => el.getAttribute('data-embed'), renderHTML: (a) => ({ 'data-embed': a.src }) } };
  },
  parseHTML() { return [{ tag: 'figure[data-embed]' }]; },
  renderHTML({ HTMLAttributes }) { return ['figure', HTMLAttributes]; },
});

const BUTTONS = [
  ['B', 'Grassetto', (c) => c.toggleBold(), 'bold'],
  ['I', 'Corsivo', (c) => c.toggleItalic(), 'italic'],
  ['H2', 'Titolo', (c) => c.toggleHeading({ level: 2 }), 'heading', { level: 2 }],
  ['H3', 'Sottotitolo', (c) => c.toggleHeading({ level: 3 }), 'heading', { level: 3 }],
  ['•', 'Elenco puntato', (c) => c.toggleBulletList(), 'bulletList'],
  ['1.', 'Elenco numerato', (c) => c.toggleOrderedList(), 'orderedList'],
  ['❝', 'Citazione', (c) => c.toggleBlockquote(), 'blockquote'],
  ['</>', 'Codice', (c) => c.toggleCodeBlock(), 'codeBlock'],
  ['—', 'Separatore', (c) => c.setHorizontalRule()],
];

function setup(textarea) {
  const wrap = document.createElement('div');
  wrap.className = 'ed';
  const bar = document.createElement('div');
  bar.className = 'ed-bar';
  bar.setAttribute('role', 'toolbar');
  bar.setAttribute('aria-label', 'Formattazione');
  const area = document.createElement('div');
  area.className = 'ed-area prose';
  textarea.parentNode.insertBefore(wrap, textarea);
  wrap.append(bar, area, textarea);
  textarea.hidden = true;

  const editor = new Editor({
    element: area,
    injectCSS: false, // la CSP vieta gli stili inline: CSS in admin.css
    extensions: [
      StarterKit.configure({ heading: { levels: [2, 3, 4] }, link: { openOnClick: false, protocols: ['mailto', 'tel'] } }),
      Image,
      ...(textarea.hasAttribute('data-footnotes') ? [Footnote] : []),
      ...(textarea.hasAttribute('data-embeds') ? [Embed] : []),
    ],
    content: textarea.value,
    editorProps: { attributes: { 'aria-label': textarea.getAttribute('aria-label') || 'Contenuto', role: 'textbox', 'aria-multiline': 'true' } },
    onUpdate: ({ editor }) => { textarea.value = editor.getHTML(); textarea.dispatchEvent(new Event('input')); },
    onSelectionUpdate: () => refresh(),
    onTransaction: () => refresh(),
  });

  const buttons = [];
  const add = (label, title, run, active, attrs) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.textContent = label;
    b.title = title;
    b.setAttribute('aria-label', title);
    b.addEventListener('click', () => { run(editor.chain().focus()).run(); refresh(); });
    bar.appendChild(b);
    if (active) buttons.push([b, active, attrs]);
  };
  BUTTONS.forEach((b) => add(...b));
  add('🔗', 'Link', (c) => {
    const prev = editor.getAttributes('link').href || '';
    const url = window.prompt('Indirizzo del link (vuoto per rimuovere)', prev);
    if (url === null) return c;
    return url === '' ? c.unsetLink() : c.setLink({ href: url });
  }, 'link');
  add('🖼', 'Immagine (URL dalla libreria Media)', (c) => {
    const src = window.prompt('URL immagine (es. /media/uploads/2026/05/foto.webp)');
    if (!src) return c;
    const alt = window.prompt('Testo alternativo (descrizione per accessibilità)') || '';
    return c.setImage({ src, alt });
  });
  if (textarea.hasAttribute('data-embeds')) {
    add('▶', 'Video o audio (YouTube, Vimeo, Spotify, SoundCloud o file /media/…)', (c) => {
      const src = window.prompt('Indirizzo del video o dell’audio (YouTube, Vimeo, Spotify, SoundCloud, oppure /media/uploads/… .mp4/.mp3)');
      return src ? c.insertContent({ type: 'embed', attrs: { src: src.trim() } }) : c;
    });
  }
  if (textarea.hasAttribute('data-footnotes')) {
    add('¹', 'Nota a piè di pagina', (c) => {
      const id = 'n' + Math.random().toString(36).slice(2, 10);
      const tpl = document.querySelector('template[data-note-template]');
      const list = document.querySelector('[data-notes-list]');
      if (tpl && list) {
        const row = tpl.content.firstElementChild.cloneNode(true);
        row.querySelectorAll('[name]').forEach((el) => { el.name = el.name.replace('__ID__', id); });
        list.appendChild(row);
        setTimeout(() => row.querySelector('textarea').focus(), 0);
      }
      return c.insertContent({ type: 'footnote', attrs: { id } });
    });
  }
  add('↶', 'Annulla', (c) => c.undo());
  add('↷', 'Ripeti', (c) => c.redo());

  const html = document.createElement('button');
  html.type = 'button';
  html.textContent = 'HTML';
  html.title = 'Modifica il codice HTML';
  html.className = 'ed-html';
  html.addEventListener('click', () => {
    const source = !textarea.hidden;
    if (source) editor.commands.setContent(textarea.value, { emitUpdate: false });
    textarea.hidden = source;
    area.hidden = !source;
    html.setAttribute('aria-pressed', String(!source));
  });
  bar.appendChild(html);

  function refresh() {
    buttons.forEach(([b, name, attrs]) => b.classList.toggle('is-active', editor.isActive(name, attrs)));
  }
  textarea.form && textarea.form.addEventListener('submit', () => { if (textarea.hidden) textarea.value = editor.getHTML(); });
}

document.querySelectorAll('textarea[data-editor]').forEach(setup);
// Usato dal builder delle pagine per i campi di testo creati dinamicamente.
window.gfEditor = setup;
