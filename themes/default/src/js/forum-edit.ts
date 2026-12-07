/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

import { required } from './dom';
import { focusEditor, setUpEditors, whenEditorReady } from './editor';

/**
 * Editing a post in its place on the page of the topic.
 *
 *     <a href="/forum/edit-post/12/" data-forum-edit>Edit</a>
 *
 * The link asks for the form with X-Requested-With and the controller answers with it alone, a
 * region of the live list named after the post (edit-post-live.twig). The form stands in the post
 * in place of its text, and the live list of the topic sends it: the posts come back with the post
 * changed, or the region with what was wrong and the text kept. Cancel puts the post back.
 *
 * Without the script, and when the form could not be had, the link opens the page of the form.
 */
const OPEN = 'site-forum-post--editing';

document.addEventListener('click', async event => {
  const cancel = (event.target as Element).closest('[data-forum-edit-cancel]');
  if (cancel) {
    close(cancel.closest('[data-comment]'));
    return;
  }

  const link = (event.target as Element).closest('a[data-forum-edit]');
  if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
    return;
  }

  const post = link.closest('[data-comment]');
  if (!post || !post.closest('[data-live-list]')) {
    return;
  }

  event.preventDefault();
  if (post.classList.contains(OPEN)) {
    focus(post);
    return;
  }

  link.setAttribute('aria-busy', 'true');
  try {
    const response = await fetch(link.href, {
      headers: {'X-Requested-With': 'XMLHttpRequest'},
      credentials: 'same-origin',
      cache: 'no-store',
    });
    if (!response.ok) {
      throw new Error('The form of editing answered ' + response.status);
    }

    const template = document.createElement('template');
    template.innerHTML = await response.text();
    const form = template.content.querySelector('[data-forum-edit-form]');
    if (!form) {
      throw new Error('The answer holds no form of editing.');
    }

    required(post, '.site-comment__body', HTMLElement).after(form);
    post.classList.add(OPEN);
    setUpEditors(form);
    focus(post);
  } catch {
    window.location.assign(link.href);
  } finally {
    link.removeAttribute('aria-busy');
  }
});

function focus(post: HTMLElement): void {
  const field = post.querySelector('[data-forum-edit-form] [data-editor]');
  whenEditorReady(field).then(editor => editor ? focusEditor(editor) : field?.querySelector('textarea')?.focus());
}

function close(post: HTMLElement | null): void {
  if (!post) {
    return;
  }

  const form = post.querySelector('[data-forum-edit-form]');
  const field = form?.querySelector('[data-editor]');
  whenEditorReady(field).then(editor => editor?.destroy());
  form?.remove();
  post.classList.remove(OPEN);
  // The link lives in the closed menu of the post: its button takes the focus back.
  const link = post.querySelector('a[data-forum-edit]');
  (link?.closest('details:not([open])')?.querySelector('summary') ?? link)?.focus();
}
