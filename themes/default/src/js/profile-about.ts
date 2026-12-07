// "About myself" on a profile: a long text is cut to a few lines with a fade and a button that
// opens it. Without the script, and for a short text, the whole text simply stays visible.
import { required } from './dom';

const CLAMPED = 'site-profile__about--clamped';
// The cut has to save at least this much height to be worth a button.
const SLACK = 48;

for (const about of document.querySelectorAll<HTMLElement>('[data-profile-about]')) {
    const body = required(about, '.site-profile__about-body', HTMLElement);
    about.classList.add(CLAMPED);
    if (body.scrollHeight <= body.clientHeight + SLACK) {
        about.classList.remove(CLAMPED);
        continue;
    }

    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'site-profile__about-toggle';
    toggle.textContent = about.dataset.expandLabel ?? '';
    toggle.setAttribute('aria-expanded', 'false');
    toggle.addEventListener('click', () => {
        const open = about.classList.toggle(CLAMPED) === false;
        toggle.textContent = (open ? about.dataset.collapseLabel : about.dataset.expandLabel) ?? '';
        toggle.setAttribute('aria-expanded', String(open));
    });
    about.append(toggle);
}
