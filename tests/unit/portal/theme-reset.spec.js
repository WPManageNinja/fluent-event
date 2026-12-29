import { describe, it, expect } from 'vitest';
import { resolve } from 'node:path';
import { compile } from 'sass';

const css = compile(resolve(__dirname, '../../../resources/portal/portal.scss')).css;

// The reset strong enough to beat a theme's `a:focus` or `.entry-content h2`: the one that repeats the class.
const reset = css.match(/^(\.fe-portal\.fe-portal\.fe-portal [^{]+) \{\s*all: revert;/m)[1];

const page = (html) => {
    document.body.innerHTML = `<div class="fe-portal">${html}</div>`;
    return document.querySelector('.fe-portal').firstElementChild;
};

describe('theme styles stay out of the public pages', () => {
    it.each(['fe-calendar-head__today', 'fe-switch__option', 'fe-pagination__link', 'fe-event-page__calendar-link'])(
        "clears a theme's link background from %s",
        (name) => {
            expect(page(`<a class="${name}" href="#">Link</a>`).matches(reset)).toBe(true);
        }
    );

    it.each(['h1', 'h2', 'h3', 'h4', 'h5', 'h6'])("clears a theme's colour from an %s typed in a description", (tag) => {
        const description = page(`<div class="fe-event-page__description"><${tag}>Agenda</${tag}></div>`);

        expect(description.firstElementChild.matches(reset)).toBe(true);
    });

    it('sets the description heading sizes above that reset', () => {
        expect(css).toMatch(/\.fe-portal\.fe-portal \.fe-event-page__description :is\(h1, h2\) \{\s*font-size: 18px;/);
    });
});
