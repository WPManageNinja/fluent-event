<?php
/**
 * Admin topbar template, built as FluentCRM's (fluent-crm/app/Views/admin/new_menu_page.php): logo on the left,
 * the menu centred, search / settings / theme / Pro on the right, a slide-in menu below 1100px.
 * Variables are extracted from the array passed by AdminMenuHandler::render() via the framework view renderer.
 *
 * @var string $slug           Plugin slug.
 * @var string $baseUrl        SPA base URL (admin.php?page=...#/).
 * @var string $name           Plugin display name.
 * @var string $logoIcon       FluentEvent's icon mark.
 * @var array  $menuItems      Center topbar items (may carry 'children').
 * @var array  $rightMenuItems Right topbar items.
 * @var string $upgradeUrl     Upgrade to Pro address; empty until one is set.
 */
defined('ABSPATH') || exit;

use FluentEvent\App\Services\Icon;
?>
<div id="<?php echo esc_attr( $slug ); ?>-app" class="fe-app">

    <div class="fe-navbar">
        <div class="fe-navbar__logo">
            <a href="<?php echo esc_url( $baseUrl ); ?>">
                <img class="fe-navbar__logo-img"
                     src="<?php echo esc_url( $logoIcon ); ?>"
                     width="32"
                     height="32"
                     alt="<?php echo esc_attr( $name ); ?>" />
            </a>
        </div>

        <div class="fe-navbar__center">
            <nav class="fe-navbar__links" id="fe-navbar-links" aria-label="<?php echo esc_attr__( 'Primary', 'fluent-event' ); ?>">
                <button type="button" class="fe-navbar__close" aria-label="<?php echo esc_attr__( 'Close menu', 'fluent-event' ); ?>">
                    <?php echo Icon::CRM_CLOSE; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG constant ?>
                </button>

                <?php foreach ( $menuItems as $fluentEventMenuItem ) :
                    $fluentEventHasChildren = ! empty( $fluentEventMenuItem['children'] ); ?>
                    <div class="fe-navbar__link-wrapper<?php echo $fluentEventHasChildren ? ' fe-navbar__link-wrapper--has-menu' : ''; ?>"
                         data-key="<?php echo esc_attr( $fluentEventMenuItem['key'] ); ?>">
                        <a class="fe-navbar__link"
                           href="<?php echo esc_url( $fluentEventMenuItem['permalink'] ); ?>"
                           <?php echo $fluentEventHasChildren ? 'aria-haspopup="true"' : ''; ?>>
                            <span class="fe-navbar__link-text"><?php echo esc_html( $fluentEventMenuItem['label'] ); ?></span>
                            <?php if ( $fluentEventHasChildren ) : ?>
                                <span class="fe-navbar__caret"><?php echo Icon::NAV_CHEVRON_DOWN; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG constant ?></span>
                            <?php endif; ?>
                        </a>

                        <?php if ( $fluentEventHasChildren ) : ?>
                            <?php // Opens on hover and on keyboard focus, as FluentCRM's submenus do. ?>
                            <div class="fe-navbar__submenu">
                                <?php foreach ( $fluentEventMenuItem['children'] as $fluentEventChildItem ) : ?>
                                    <a class="fe-navbar__link fe-navbar__submenu-link"
                                       data-key="<?php echo esc_attr( $fluentEventChildItem['key'] ); ?>"
                                       href="<?php echo esc_url( $fluentEventChildItem['permalink'] ); ?>">
                                        <?php echo esc_html( $fluentEventChildItem['label'] ); ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </nav>
        </div>

        <div class="fe-navbar__settings">
            <?php // Opens the app's search dialog (components/GlobalSearch.vue), as "/" does. ?>
            <button type="button"
                    class="fe-navbar__icon-btn fe-navbar__search"
                    data-fe-search
                    aria-haspopup="dialog"
                    aria-keyshortcuts="/"
                    title="<?php echo esc_attr__( 'Search', 'fluent-event' ); ?>"
                    aria-label="<?php echo esc_attr__( 'Search events, guests and calendars', 'fluent-event' ); ?>">
                <?php echo Icon::NAV_SEARCH; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG constant ?>
                <span class="fe-navbar__kbd" aria-hidden="true">/</span>
            </button>

            <div class="fe-navbar__icons">
            <div class="fe-navbar__link-wrapper" data-key="color_mode">
                <button type="button"
                        class="fe-navbar__icon-btn fe-navbar__color-mode"
                        aria-label="<?php echo esc_attr__( 'Color theme', 'fluent-event' ); ?>"
                        title="<?php echo esc_attr__( 'Color theme', 'fluent-event' ); ?>"
                        aria-haspopup="menu"
                        aria-expanded="false"
                        aria-controls="fe-navbar-color-mode-menu"
                        onclick="fluentEventToggleNavbarDropdown('fe-navbar-color-mode-menu')">
                    <?php echo Icon::NAV_THEME; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG constant ?>
                </button>

                <div class="fe-navbar__dropdown"
                     id="fe-navbar-color-mode-menu"
                     role="menu"
                     aria-label="<?php echo esc_attr__( 'Color theme', 'fluent-event' ); ?>">
                    <?php
                    $fluentEventColorModes = [
                        'light'  => [ __( 'Light', 'fluent-event' ), Icon::RI_SUN ],
                        'dark'   => [ __( 'Dark', 'fluent-event' ), Icon::RI_MOON ],
                        'system' => [ __( 'System', 'fluent-event' ), Icon::RI_COMPUTER ],
                    ];
                    foreach ( $fluentEventColorModes as $fluentEventMode => $fluentEventModeItem ) : ?>
                        <button type="button"
                                class="fe-navbar__link fe-navbar__mode-item"
                                role="menuitemradio"
                                aria-checked="false"
                                data-mode="<?php echo esc_attr( $fluentEventMode ); ?>"
                                onclick="fluentEventSetColorMode('<?php echo esc_attr( $fluentEventMode ); ?>')">
                            <?php echo $fluentEventModeItem[1]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG constant ?>
                            <span class="fe-navbar__link-text"><?php echo esc_html( $fluentEventModeItem[0] ); ?></span>
                            <span class="fe-navbar__mode-check"><?php echo Icon::RI_CHECK; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG constant ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php foreach ( $rightMenuItems as $fluentEventRightMenuItem ) : ?>
                <div class="fe-navbar__link-wrapper"
                     data-key="<?php echo esc_attr( $fluentEventRightMenuItem['key'] ); ?>">
                    <a class="fe-navbar__link fe-navbar__icon-btn"
                       href="<?php echo esc_url( $fluentEventRightMenuItem['permalink'] ); ?>"
                       aria-label="<?php echo esc_attr( $fluentEventRightMenuItem['label'] ); ?>"
                       title="<?php echo esc_attr( $fluentEventRightMenuItem['label'] ); ?>">
                        <?php echo Icon::NAV_SETTINGS; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG constant ?>
                    </a>
                </div>
            <?php endforeach; ?>
            </div>

            <button type="button"
                    class="fe-navbar__menu-toggle"
                    aria-label="<?php echo esc_attr__( 'Toggle menu', 'fluent-event' ); ?>"
                    aria-expanded="false"
                    aria-controls="fe-navbar-links"
                    onclick="fluentEventToggleMobileMenu()">
                <span></span>
                <span></span>
                <span></span>
            </button>

            <?php if ( $upgradeUrl ) : ?>
                <a class="fe-navbar__upgrade" href="<?php echo esc_url( $upgradeUrl ); ?>" target="_blank" rel="noopener">
                    <?php echo esc_html__( 'Upgrade to Pro', 'fluent-event' ); ?>
                </a>
            <?php else : ?>
                <?php // No Pro plugin yet: shown as designed, not a link until fluent_event/upgrade_url gives it one. ?>
                <span class="fe-navbar__upgrade"><?php echo esc_html__( 'Upgrade to Pro', 'fluent-event' ); ?></span>
            <?php endif; ?>
        </div>
    </div>

    <div class="fe-app__body">
        <div id="<?php echo esc_attr( $slug ); ?>-router" class="fe-app__canvas"></div>
    </div>
</div>
