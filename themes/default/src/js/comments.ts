/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

import type { ClassicEditor } from 'ckeditor5';
import { required } from './dom';
import { clearEditor, focusEditor, whenEditorReady } from './editor';

/** The label above the form that says which comment the text answers. */
interface ReplyLabel {
  set(comment: HTMLElement): void;
  clear(): void;
}

const SMILEY_MARK = '\uE000';

// A discussion of the core (components/comments/discussion.twig), on a page of its own or within
// the page of a module, and the guestbook, whose entries answer one another the same way. The
// comments are swapped by the live list, so the clicks are taken on the whole discussion.
document.querySelectorAll('[data-comments]').forEach(discussion => {
  const field = discussion.querySelector('input[data-comment-reply-field]')?.form?.querySelector('[data-editor]');
  const reply = replyLabel(discussion);
  if (field) {
    whenEditorReady(field).then(editor => {
      if (editor) enableQuotes(discussion, editor, reply);
    });
  }

  discussion.addEventListener('click', event => {
    const answer = (event.target as Element).closest('[data-comment-reply]');
    if (answer && reply) {
      event.preventDefault();
      const comment = answer.closest('[data-comment]');
      if (comment) reply.set(comment);
      whenEditorReady(field).then(editor => editor ? focusEditor(editor) : field?.querySelector('textarea')?.focus());
      return;
    }

    // The comment an answer recalls is shown where it is when it is on this page; its address
    // finds the page it is on otherwise.
    const recalled = (event.target as Element).closest('[data-comment-reply-to]');
    if (recalled && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
      const target = discussion.querySelector('[data-comment-id="' + CSS.escape(recalled.dataset.commentReplyTo ?? '') + '"]');
      if (target) {
        event.preventDefault();
        location.hash = target.id;
      }
      return;
    }

    // So is the one a quote names.
    const quoted = (event.target as Element).closest('[data-comment-body] blockquote a');
    if (quoted && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
      const target = discussion.querySelector('[data-message-link][href="' + CSS.escape(quoted.getAttribute('href') ?? '') + '"]')?.closest('[data-comment]');
      if (target) {
        event.preventDefault();
        location.hash = target.id;
      }
    }
  });

  // The comment sent by the live list was taken unless the answer brought an error: the form
  // starts empty then, and answers nobody.
  discussion.addEventListener('live-list:update', event => {
    const form = event.detail.form;
    if (!form?.matches('[data-comment-form]') || discussion.querySelector('[data-live-list-region="comment-error"] .alert')) return;
    const editorField = form.querySelector('[data-editor]');
    if (editorField) clearEditor(editorField);
    // The files went with the post in the forum.
    for (const files of form.querySelectorAll('input[type="file"]')) files.value = '';
    reply?.clear();
  });
});

// The label above the form that says which comment the text answers, and the field that sends it.
function replyLabel(discussion: HTMLElement): ReplyLabel | null {
  const input = discussion.querySelector('input[data-comment-reply-field]');
  const label = discussion.querySelector('[data-comment-reply-label]');
  if (!input || !label) return null;

  const clear = () => {
    input.value = '';
    label.hidden = true;
  };
  required(label, '[data-comment-reply-cancel]', HTMLElement).addEventListener('click', clear);

  return {
    set(comment) {
      // Built from text nodes: the name and the text are user content.
      input.value = comment.dataset.commentId ?? '';
      required(label, '[data-comment-reply-name]', HTMLElement).textContent = required(comment, '[data-comment-author]', HTMLElement).textContent.trim();
      required(label, '[data-comment-reply-excerpt]', HTMLElement).replaceChildren(...ownWords(comment));
      label.hidden = false;
    },
    clear,
  };
}

// The start of the words of the comment, the quotes it holds left out and its smilies kept: they
// are drawn within the line. The words are text nodes, the pictures those of the page.
function ownWords(comment: HTMLElement): (string | Element)[] {
  const body = required(comment, '[data-comment-body]', HTMLElement).cloneNode(true) as HTMLElement;
  body.querySelectorAll('blockquote').forEach(quote => quote.remove());
  // A smiley counts as one character: a mark of the private area stands in for it until the text is cut.
  const smilies = [...body.querySelectorAll('img.smiley')].map(smiley => smiley.closest('picture') ?? smiley);
  for (const smiley of smilies) smiley.replaceWith(SMILEY_MARK);
  const text = body.textContent.replace(/\s+/g, ' ').trim();
  const cut = text.length > 80 ? text.slice(0, 80).trimEnd() + '…' : text;
  return cut.split(SMILEY_MARK).flatMap((words, index) => index === 0 ? [words] : [smilies[index - 1] ?? '', words]);
}

// The words of the comment by paragraphs, the quotes it holds left out: under the name of its
// author they would pass for their words.
function ownParagraphs(comment: HTMLElement): string[] {
  const body = required(comment, '[data-comment-body]', HTMLElement).cloneNode(true) as HTMLElement;
  body.querySelectorAll('blockquote').forEach(quote => quote.remove());
  // A paragraph separator is no character a text holds, unlike the line breaks of its markup.
  body.querySelectorAll('p, li, h2, h3, h4, br, pre, figure, td').forEach(block => block.after('\u2029'));
  return body.textContent.split('\u2029').map(line => line.replace(/\s+/g, ' ').trim()).filter(line => line !== '');
}

// The quote of a comment: the name of its author, the link to it, and its words. The server knows
// by the link that the text quotes what it answers, and makes the same quote where the script does
// not run (Johncms\Comments\Application\MessageQuote).
function quoteOf(comment: HTMLElement): HTMLElement {
  // Built from text nodes: the quoted comment is user content.
  const quote = document.createElement('blockquote');
  const author = required(comment, '[data-comment-author]', HTMLElement).textContent.trim();
  const link = document.createElement('a');
  link.setAttribute('href', required(comment, '[data-message-link]', HTMLElement).getAttribute('href') ?? '');
  link.textContent = author;
  const opening = document.createElement('p');
  opening.append(link, ':');
  quote.append(opening);
  for (const line of ownParagraphs(comment)) {
    const paragraph = document.createElement('p');
    paragraph.textContent = line;
    quote.append(paragraph);
  }
  return quote;
}

// A quote needs the editor of the form, so its buttons appear once the editor is ready. The text
// quoted is answered too.
function enableQuotes(discussion: HTMLElement, editor: ClassicEditor, reply: ReplyLabel | null): void {
  const reveal = () => {
    for (const button of discussion.querySelectorAll('[data-comment-quote]')) {
      button.hidden = false;
    }
  };
  reveal();
  discussion.addEventListener('live-list:update', reveal);

  discussion.addEventListener('click', event => {
    const comment = (event.target as Element).closest('[data-comment-quote]')?.closest('[data-comment]');
    if (!comment) return;
    // In the forum the button is a link to the page of the answer, the way without the script.
    event.preventDefault();
    const view = editor.data.processor.toView(quoteOf(comment).outerHTML + '<p></p>');
    editor.model.insertContent(editor.data.toModel(view));
    reply?.set(comment);
    focusEditor(editor);
  });
}
