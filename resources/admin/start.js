import app from '@/bootstrap';
import router from '@/router';
import config from '@/bootstrap/config';
import { ElLoading } from 'element-plus';

if (typeof __webpack_public_path__ !== 'undefined') {
	if (config && config.asset_url) {
		__webpack_public_path__ = config.asset_url;
	}
}

app.vue.use(ElLoading);

const appRouter = router(app.vue);
app.vue.use(appRouter);

appRouter.afterEach((to) => {
    const activeKey = to.meta?.active_menu;

    jQuery('.fe-navbar__link')
        .removeClass('fe-navbar__link--active')
        .removeAttr('aria-current');

    if (activeKey) {
        jQuery(`.fe-navbar__link-wrapper[data-key="${activeKey}"] > .fe-navbar__link`)
            .addClass('fe-navbar__link--active')
            .attr('aria-current', 'page');
    }
    
    if (to.name) {
        jQuery(`.fe-navbar__dropdown .fe-navbar__link[data-key="${to.name}"], .fe-navbar__submenu .fe-navbar__link[data-key="${to.name}"]`)
            .addClass('fe-navbar__link--active')
            .attr('aria-current', 'page');
    }

    jQuery('#adminmenu .wp-submenu li.current, #adminmenu .wp-submenu a.current')
        .removeClass('current');

    jQuery('#adminmenu .wp-submenu a[aria-current]').removeAttr('aria-current');

    if (activeKey) {
        const base = (config.baseUrl || '').replace(/#\/?$/, '');
        const page = base.includes('?')
            ? base.slice(base.indexOf('?'))
            : `?page=${config.slug}`;
        const group = activeKey === 'dashboard' ? page : `${page}#/${activeKey}`;
        const exact = jQuery(`#adminmenu .wp-submenu a[href$="${page}${to.href}"]`);
        const match = exact.length
            ? exact
            : jQuery(`#adminmenu .wp-submenu a[href$="${group}"]`);

        match.addClass('current')
            .attr('aria-current', 'page')
            .parent()
            .addClass('current');
    }
});

// wp-admin pins its footer to the bottom of the window, over the app, which scrolls on its own.
// At the end of the app body it follows the page instead, and shows only once you reach the end.
const footer = document.getElementById('wpfooter');
const appBody = document.querySelector('.fe-app__body');

if (footer && appBody) {
    appBody.appendChild(footer);
}

app.vue.mount(`#${config.slug}-router`);
