import fs from 'fs';
import path from 'path';
import { describe, it, expect } from 'vitest';
import pkg from '../../package.json';
import lock from '../../package-lock.json';
import composer from '../../composer.json';

// .claude/rules/deps-build.md: a range lets a lockfile refresh ship a new version into the bundle unreviewed.
describe('runtime dependencies', () => {
    it.each(Object.entries(pkg.dependencies))('pins %s to the locked version', (name, version) => {
        expect(version).toMatch(/^\d+\.\d+\.\d+$/);
        expect(version).toBe(lock.packages[`node_modules/${name}`].version);
        expect(lock.packages[''].dependencies[name]).toBe(version);
    });
});

// WordPress.org review asks for every bundled library's licence; a new runtime dep must be credited or marked unbundled here.
describe('readme credits', () => {
    const readme = fs.readFileSync(path.resolve(__dirname, '../../readme.txt'), 'utf8');
    const credits = readme.split('== Credits ==')[1]?.split('\n== ')[0] || '';
    const credited = {
        echarts: 'Apache ECharts (Apache-2.0)',
        vue: 'Vue (MIT)',
        'vue-router': 'Vue Router (MIT)',
        'element-plus': 'Element Plus (MIT)',
        '@element-plus/icons-vue': 'Element Plus (MIT)',
        '@milkdown/crepe': 'Milkdown (MIT)',
        lodash: null, // nothing in resources/ imports it, so the bundle carries none
        'wpfluent/framework': 'WPFluent Framework (MIT)',
        'woocommerce/action-scheduler': 'Action Scheduler (GPL-3.0-or-later)'
    };

    it.each([...Object.keys(pkg.dependencies), ...Object.keys(composer.require)])('credits %s', (name) => {
        expect(credited).toHaveProperty([name]);
        if (credited[name]) {
            expect(credits).toContain(credited[name]);
        }
    });

    it.each(['Parsedown (MIT)', 'ZRender (BSD-3-Clause)'])('credits %s, which ships without a direct dependency', (credit) => {
        expect(credits).toContain(credit);
    });
});
