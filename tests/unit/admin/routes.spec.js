import { describe, it, expect } from 'vitest';
import fs from 'fs';
import { fileURLToPath } from 'url';
import { createRouter, createMemoryHistory } from 'vue-router';
import routes from '@/router/routes';

const read = (relative) => fs.readFileSync(fileURLToPath(new URL(relative, import.meta.url)), 'utf8');
const menuHandler = read('../../../app/Hooks/Handlers/AdminMenuHandler.php');

const methodBody = (php, name) => php.slice(php.indexOf(`function ${name}(`), php.indexOf('function ', php.indexOf(`function ${name}(`) + 9));

// [key, path] for each topbar entry; '' is the dashboard, which links to the bare base URL.
const menuEntries = (php) => [...php.matchAll(
    /'key'\s*=>\s*'(\w+)',\s*'label'\s*=>\s*__\([^)]*\),\s*'permalink'\s*=>\s*\$this->baseUrl(?:\s*\.\s*'([^']*)')?/g
)].map(([, key, path]) => [key, path || '']);

// The centre items: each a single link, none with a dropdown.
const centerBody = methodBody(menuHandler, 'getMenuItemsList');
const centerItems = menuEntries(centerBody);
const rightItems = menuEntries(methodBody(menuHandler, 'getRightMenuItemsList'));
const wrapperItems = [...centerItems, ...rightItems];

const flatten = (list, parent = '') => list.flatMap(route => {
    const path = route.path.startsWith('/') ? route.path : `${parent}/${route.path}`;
    return [{ ...route, path }, ...flatten(route.children || [], path)];
});
const allRoutes = flatten(routes);
const pageRoutes = allRoutes.filter(route => route.name && route.name !== 'notfound');
const router = createRouter({ history: createMemoryHistory(), routes });

describe('admin routes', () => {
    it('finds the topbar entries in AdminMenuHandler', () => {
        // Guards the regexes: a refactor of the PHP must fail here, not pass every test below vacuously.
        expect(centerItems.map(([key]) => key)).toEqual(['dashboard', 'events', 'calendars']);
        expect(rightItems.map(([key]) => key)).toEqual(['settings']);
        // Events is one link to the events page, like the others: no dropdown.
        expect(centerBody).not.toContain("'children'");
    });

    it('gives every page an active_menu', () => {
        pageRoutes.forEach(route => {
            expect(route.meta?.active_menu, route.name).toBeTruthy();
        });
    });

    it('only names active_menu keys the PHP topbar renders as a wrapper', () => {
        // start.js highlights `.fe-navbar__link-wrapper[data-key="<active_menu>"]`.
        const wrapperKeys = wrapperItems.map(([key]) => key);

        pageRoutes.forEach(route => {
            expect(wrapperKeys, route.name).toContain(route.meta.active_menu);
        });
    });

    it('opens the page each topbar link points to under its own active_menu', () => {
        wrapperItems.forEach(([key, path]) => {
            expect(router.resolve(`/${path}`).meta.active_menu, key).toBe(key);
        });
    });

    // Only site administrators reach the admin app; per-page permissions are a Pro feature.
    it('gates no page in the browser', () => {
        allRoutes.forEach(route => {
            expect(route.meta?.middleware, route.path).toBeUndefined();
        });
    });

    it('sends an unknown path to the not-found page', () => {
        expect(router.resolve('/no-such-page').name).toBe('notfound');
    });
});
