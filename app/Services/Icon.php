<?php

namespace FluentEvent\App\Services;

/**
 * SVG icons for PHP-rendered markup.
 *
 * Each icon is a plain constant holding a complete <svg> string, so a view
 * asks for one by name and echoes it.
 */
class Icon
{

    // CALENDAR, GRID, TIMELINE, VIDEO, MAP_PIN, CLOCK and TICKET are Element Plus's Calendar, Grid, Tickets,
    // VideoCamera, MapLocation, Clock and Ticket: the icons the community portal draws, so both pages match.
    /**
     * Calendar
     */
    const CALENDAR = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 1024 1024" aria-hidden="true">'
        . '<path fill="currentColor" d="M128 384v512h768V192H768v32a32 32 0 1 1-64 0v-32H320v32a32 32 0 0 1-64 0v-32H128v128h768v64zm192-256h384V96a32 32 0 1 1 64 0v32h160a32 32 0 0 1 32 32v768a32 32 0 0 1-32 32H96a32 32 0 0 1-32-32V160a32 32 0 0 1 32-32h160V96a32 32 0 0 1 64 0zm-32 384h64a32 32 0 0 1 0 64h-64a32 32 0 0 1 0-64m0 192h64a32 32 0 1 1 0 64h-64a32 32 0 1 1 0-64m192-192h64a32 32 0 0 1 0 64h-64a32 32 0 0 1 0-64m0 192h64a32 32 0 1 1 0 64h-64a32 32 0 1 1 0-64m192-192h64a32 32 0 1 1 0 64h-64a32 32 0 1 1 0-64m0 192h64a32 32 0 1 1 0 64h-64a32 32 0 1 1 0-64"/>'
        . '</svg>';

    // The FluentCommunity menu item's own outline calendar, drawn to match fcom's menu icons.
    const MENU_CALENDAR = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true">'
        . '<path d="M6.66667 1.66699V4.16699M13.3333 1.66699V4.16699M2.5 7.50033H17.5M4.16667 3.33366H15.8333C16.7538 3.33366 17.5 4.07985 17.5 5.00033V16.667C17.5 17.5875 16.7538 18.3337 15.8333 18.3337H4.16667C3.24619 18.3337 2.5 17.5875 2.5 16.667V5.00033C2.5 4.07985 3.24619 3.33366 4.16667 3.33366Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg>';

    /**
     * Grid — the Cards view.
     */
    const GRID = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 1024 1024" aria-hidden="true">'
        . '<path fill="currentColor" d="M640 384v256H384V384zm64 0h192v256H704zm-64 512H384V704h256zm64 0V704h192v192zm-64-768v192H384V128zm64 0h192v192H704zM320 384v256H128V384zm0 512H128V704h192zm0-768v192H128V128z"/>'
        . '</svg>';

    /**
     * Tickets — the Timeline view.
     */
    const TIMELINE = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 1024 1024" aria-hidden="true">'
        . '<path fill="currentColor" d="M192 128v768h640V128zm-32-64h704a32 32 0 0 1 32 32v832a32 32 0 0 1-32 32H160a32 32 0 0 1-32-32V96a32 32 0 0 1 32-32m160 448h384v64H320zm0-192h192v64H320zm0 384h384v64H320z"/>'
        . '</svg>';

    /**
     * Video camera — an online event.
     */
    const VIDEO = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 1024 1024" aria-hidden="true">'
        . '<path fill="currentColor" d="M704 768V256H128v512zm64-416 192-96v512l-192-96v128a32 32 0 0 1-32 32H96a32 32 0 0 1-32-32V224a32 32 0 0 1 32-32h640a32 32 0 0 1 32 32zm0 71.552v176.896l128 64V359.552zM192 320h192v64H192z"/>'
        . '</svg>';

    /**
     * Map location — an in-person event.
     */
    const MAP_PIN = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 1024 1024" aria-hidden="true">'
        . '<path fill="currentColor" d="M800 416a288 288 0 1 0-576 0c0 118.144 94.528 272.128 288 456.576C705.472 688.128 800 534.144 800 416M512 960C277.312 746.688 160 565.312 160 416a352 352 0 0 1 704 0c0 149.312-117.312 330.688-352 544"/>'
        . '<path fill="currentColor" d="M512 448a64 64 0 1 0 0-128 64 64 0 0 0 0 128m0 64a128 128 0 1 1 0-256 128 128 0 0 1 0 256m345.6 192L960 960H672v-64H352v64H64l102.4-256zm-68.928 0H235.328l-76.8 192h706.944z"/>'
        . '</svg>';

    const CHEVRON_LEFT = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true">'
        . '<path d="M12.5 15L7.5 10L12.5 5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg>';

    const CHEVRON_RIGHT = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true">'
        . '<path d="M7.5 15L12.5 10L7.5 5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg>';

    const CHEVRON_DOWN = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">'
        . '<path d="M4 6l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg>';

    /**
     * Check and cross — RSVP going / not going, and the Registered mark.
     */
    const CHECK = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 16 16" fill="none" aria-hidden="true">'
        . '<path d="M3.5 8.5l3 3 6-7" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg>';

    // The already-registered warning.
    const WARNING = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 16 16" fill="none" aria-hidden="true">'
        . '<path d="M8 3.5v5.5M8 12.25v.25" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/>'
        . '</svg>';

    const CROSS = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 16 16" fill="none" aria-hidden="true">'
        . '<path d="M4.5 4.5l7 7m0-7l-7 7" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/>'
        . '</svg>';

    // The waitlist glyph for round badges, beside CHECK and CROSS; the portal's icons.js draws the same one.
    const CLOCK_SMALL = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 16 16" fill="none" aria-hidden="true">'
        . '<circle cx="8" cy="8" r="5.75" stroke="currentColor" stroke-width="1.5"/>'
        . '<path d="M8 5v3.25l2 1.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>'
        . '</svg>';

    // An event's time.
    const CLOCK = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 1024 1024" aria-hidden="true">'
        . '<path fill="currentColor" d="M512 896a384 384 0 1 0 0-768 384 384 0 0 0 0 768m0 64a448 448 0 1 1 0-896 448 448 0 0 1 0 896"/>'
        . '<path fill="currentColor" d="M480 256a32 32 0 0 1 32 32v256a32 32 0 0 1-64 0V288a32 32 0 0 1 32-32"/>'
        . '<path fill="currentColor" d="M480 512h256q32 0 32 32t-32 32H480q-32 0-32-32t32-32"/>'
        . '</svg>';

    // Element Plus's Ticket, as the community event page's full notice shows it.
    const TICKET = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 1024 1024" aria-hidden="true">'
        . '<path fill="currentColor" d="M640 832H64V640a128 128 0 1 0 0-256V192h576v160h64V192h256v192a128 128 0 1 0 0 256v192H704V672h-64zm0-416v192h64V416z"/>'
        . '</svg>';

    /**
     * Google and Apple — the "Add to calendar" links, single colour like the community page's.
     */
    const GOOGLE = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" aria-hidden="true">'
        . '<path fill="currentColor" d="M12.48 10.92v3.28h7.84c-.24 1.84-.853 3.187-1.787 4.133-1.147 1.147-2.933 2.4-6.053 2.4-4.827 0-8.6-3.893-8.6-8.72s3.773-8.72 8.6-8.72c2.6 0 4.507 1.027 5.907 2.347l2.307-2.307C18.747 1.44 16.133 0 12.48 0 5.867 0 .307 5.387.307 12s5.56 12 12.173 12c3.573 0 6.267-1.173 8.373-3.36 2.16-2.16 2.84-5.213 2.84-7.667 0-.76-.053-1.467-.173-2.053H12.48z"/>'
        . '</svg>';

    const APPLE = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" aria-hidden="true">'
        . '<path fill="currentColor" d="M12.152 6.896c-.948 0-2.415-1.078-3.96-1.04-2.04.027-3.91 1.183-4.961 3.014-2.117 3.675-.546 9.103 1.519 12.09 1.013 1.454 2.208 3.09 3.792 3.039 1.52-.065 2.09-.987 3.935-.987 1.831 0 2.35.987 3.96.948 1.637-.026 2.676-1.48 3.676-2.948 1.156-1.688 1.636-3.325 1.662-3.415-.039-.013-3.182-1.221-3.22-4.857-.026-3.04 2.48-4.494 2.597-4.559-1.429-2.09-3.623-2.324-4.39-2.376-2-.156-3.675 1.09-4.61 1.09zM15.53 3.83c.843-1.012 1.4-2.427 1.245-3.83-1.207.052-2.662.805-3.532 1.818-.78.896-1.454 2.338-1.273 3.714 1.338.104 2.715-.688 3.559-1.701"/>'
        . '</svg>';

    // Remix Icon v4.2.0 (https://remixicon.com), Apache License 2.0 — the top bar's set, drawn in the text colour.
    const RI_SUN = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 18C8.68629 18 6 15.3137 6 12C6 8.68629 8.68629 6 12 6C15.3137 6 18 8.68629 18 12C18 15.3137 15.3137 18 12 18ZM12 16C14.2091 16 16 14.2091 16 12C16 9.79086 14.2091 8 12 8C9.79086 8 8 9.79086 8 12C8 14.2091 9.79086 16 12 16ZM11 1H13V4H11V1ZM11 20H13V23H11V20ZM3.51472 4.92893L4.92893 3.51472L7.05025 5.63604L5.63604 7.05025L3.51472 4.92893ZM16.9497 18.364L18.364 16.9497L20.4853 19.0711L19.0711 20.4853L16.9497 18.364ZM19.0711 3.51472L20.4853 4.92893L18.364 7.05025L16.9497 5.63604L19.0711 3.51472ZM5.63604 16.9497L7.05025 18.364L4.92893 20.4853L3.51472 19.0711L5.63604 16.9497ZM23 11V13H20V11H23ZM4 11V13H1V11H4Z"/></svg>';

    const RI_MOON = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M10 7C10 10.866 13.134 14 17 14C18.9584 14 20.729 13.1957 21.9995 11.8995C22 11.933 22 11.9665 22 12C22 17.5228 17.5228 22 12 22C6.47715 22 2 17.5228 2 12C2 6.47715 6.47715 2 12 2C12.0335 2 12.067 2 12.1005 2.00049C10.8043 3.27098 10 5.04157 10 7ZM4 12C4 16.4183 7.58172 20 12 20C15.0583 20 17.7158 18.2839 19.062 15.7621C18.3945 15.9187 17.7035 16 17 16C12.0294 16 8 11.9706 8 7C8 6.29648 8.08133 5.60547 8.2379 4.938C5.71611 6.28423 4 8.9417 4 12Z"/></svg>';

    const RI_COMPUTER = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M4 16H20V5H4V16ZM13 18V20H17V22H7V20H11V18H2.9918C2.44405 18 2 17.5511 2 16.9925V4.00748C2 3.45107 2.45531 3 2.9918 3H21.0082C21.556 3 22 3.44892 22 4.00748V16.9925C22 17.5489 21.5447 18 21.0082 18H13Z"/></svg>';

    const RI_CHECK = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M9.9997 15.1709L19.1921 5.97852L20.6063 7.39273L9.9997 17.9993L3.63574 11.6354L5.04996 10.2212L9.9997 15.1709Z"/></svg>';

    // FluentCRM's top bar icons (fluent-crm/app/Views/admin/new_menu_page.php), drawn in the text colour.
    const CRM_CLOSE = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><path d="M15.8337 4.1665L4.16699 15.8332M4.16699 4.1665L15.8337 15.8332" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';

    // The top bar's icons, from the FluentEvent top bar design (Figma "Topbar Navigation"), drawn in the text colour.
    const NAV_CHEVRON_DOWN = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><path d="M10 10.879L13.7125 7.1665L14.773 8.227L10 13L5.227 8.227L6.2875 7.1665L10 10.879Z" fill="currentColor"/></svg>';

    const NAV_SEARCH = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><path d="M14.5232 13.4627L17.7355 16.6742L16.6742 17.7355L13.4627 14.5232C12.2678 15.4812 10.7815 16.0022 9.25 16C5.524 16 2.5 12.976 2.5 9.25C2.5 5.524 5.524 2.5 9.25 2.5C12.976 2.5 16 5.524 16 9.25C16.0022 10.7815 15.4812 12.2678 14.5232 13.4627ZM13.0187 12.9062C13.9706 11.9274 14.5021 10.6153 14.5 9.25C14.5 6.349 12.1502 4 9.25 4C6.349 4 4 6.349 4 9.25C4 12.1502 6.349 14.5 9.25 14.5C10.6153 14.5021 11.9274 13.9706 12.9062 13.0187L13.0187 12.9062V12.9062Z" fill="currentColor"/></svg>';

    const NAV_THEME = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><path d="M8.15361 10.4991C7.81992 10.0496 7.52001 9.57734 7.25389 9.08222C7.13939 9.2999 7.05215 9.52861 6.99215 9.76835C6.93216 10.008 6.90216 10.2541 6.90216 10.5068C6.91337 11.499 7.26591 12.3428 7.9598 13.0381C8.65369 13.7334 9.49675 14.0866 10.489 14.0978C10.7417 14.0978 10.9836 14.0685 11.2147 14.0099C11.4458 13.9514 11.6729 13.8634 11.8961 13.7461C11.4011 13.48 10.9317 13.1794 10.4881 12.8443C10.0443 12.5093 9.62771 12.1471 9.23822 11.7576C8.84885 11.3681 8.48731 10.9486 8.15361 10.4991ZM12.3313 12.3339C13.0878 12.7847 13.896 13.1329 14.756 13.3784C14.2718 14.0912 13.6562 14.6461 12.9091 15.0431C12.162 15.44 11.3589 15.6385 10.5 15.6385C9.0702 15.6385 7.85633 15.1395 6.85839 14.1416C5.86045 13.1437 5.36148 11.9298 5.36148 10.5C5.36148 9.64492 5.56288 8.83998 5.96567 8.08516C6.36847 7.33023 6.92627 6.71069 7.63906 6.22654C7.88464 7.09819 8.22989 7.91224 8.67482 8.66869C9.11975 9.42526 9.65128 10.1126 10.2694 10.7306C10.8874 11.3487 11.5747 11.8832 12.3313 12.3339ZM15.3351 12.228C15.0922 12.172 14.8533 12.1055 14.6183 12.0284C14.3833 11.9514 14.1523 11.8597 13.9254 11.7534C14.0049 11.5394 14.0652 11.3272 14.1062 11.1168C14.1473 10.9064 14.1679 10.6887 14.1679 10.4638C14.1679 9.45088 13.8158 8.59242 13.1116 7.88837C12.4076 7.18421 11.5487 6.83213 10.535 6.83213C10.3267 6.83213 10.1134 6.84906 9.89511 6.88291C9.67673 6.91675 9.46821 6.97342 9.26956 7.0529C9.15587 6.82659 9.06203 6.59934 8.98803 6.37115C8.91403 6.14309 8.84785 5.90767 8.7895 5.66489C9.0702 5.56813 9.35208 5.49338 9.63512 5.44062C9.91816 5.38786 10.2065 5.36148 10.5 5.36148C11.9298 5.36148 13.1437 5.86045 14.1416 6.85839C15.1395 7.85633 15.6385 9.0702 15.6385 10.5C15.6385 10.7895 15.6151 11.0797 15.5681 11.3707C15.5212 11.6615 15.4435 11.9473 15.3351 12.228ZM9.77343 4.10093V2H11.2266V4.10093H9.77343ZM9.77343 19V16.8991H11.2266V19H9.77343ZM15.5361 6.49493L14.5093 5.4639L15.9974 3.97154L17.0243 5.00257L15.5361 6.49493ZM5.00257 17.0285L3.97575 15.9974L5.4639 14.5051L6.49073 15.5361L5.00257 17.0285ZM16.8991 11.2266V9.77343H19V11.2266H16.8991ZM2 11.2266V9.77343H4.10093V11.2266H2ZM15.9974 17.0243L14.5093 15.5403L15.5403 14.5135L17.0285 15.9974L15.9974 17.0243ZM5.4639 6.49073L3.97154 5.00257L5.00257 3.97575L6.49493 5.4639L5.4639 6.49073Z" fill="currentColor"/></svg>';

    const NAV_SETTINGS = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><path d="M2.5 10C2.5 9.35125 2.5825 8.72275 2.737 8.122C3.15135 8.14378 3.56365 8.05056 3.92833 7.85265C4.29301 7.65474 4.59586 7.35984 4.8034 7.00056C5.01095 6.64127 5.1151 6.2316 5.10436 5.81682C5.09361 5.40203 4.96837 4.9983 4.7425 4.65025C5.64921 3.75818 6.7681 3.11162 7.99375 2.7715C8.18199 3.1416 8.46898 3.4524 8.82294 3.66948C9.1769 3.88656 9.58402 4.00147 9.99925 4.00147C10.4145 4.00147 10.8216 3.88656 11.1756 3.66948C11.5295 3.4524 11.8165 3.1416 12.0047 2.7715C13.2304 3.11162 14.3493 3.75818 15.256 4.65025C15.0299 4.99837 14.9045 5.40225 14.8936 5.81722C14.8828 6.2322 14.987 6.64207 15.1946 7.00151C15.4023 7.36094 15.7054 7.65592 16.0703 7.85381C16.4352 8.0517 16.8477 8.14478 17.2622 8.12275C17.4167 8.72275 17.4992 9.35125 17.4992 10C17.4992 10.6487 17.4167 11.2772 17.2622 11.878C16.8478 11.8561 16.4354 11.9492 16.0706 12.147C15.7059 12.3449 15.4029 12.6398 15.1953 12.9991C14.9876 13.3584 14.8834 13.7681 14.8941 14.183C14.9048 14.5978 15.0301 15.0016 15.256 15.3497C14.3493 16.2418 13.2304 16.8884 12.0047 17.2285C11.8165 16.8584 11.5295 16.5476 11.1756 16.3305C10.8216 16.1134 10.4145 15.9985 9.99925 15.9985C9.58402 15.9985 9.1769 16.1134 8.82294 16.3305C8.46898 16.5476 8.18199 16.8584 7.99375 17.2285C6.7681 16.8884 5.64921 16.2418 4.7425 15.3497C4.96863 15.0016 5.09405 14.5977 5.10488 14.1828C5.11571 13.7678 5.01152 13.3579 4.80386 12.9985C4.59619 12.6391 4.29314 12.3441 3.92823 12.1462C3.56332 11.9483 3.15078 11.8552 2.73625 11.8773C2.5825 11.278 2.5 10.6495 2.5 10ZM6.103 12.25C6.5755 13.0682 6.7105 14.0095 6.526 14.893C6.832 15.1105 7.1575 15.2987 7.49875 15.4555C8.18625 14.8396 9.07698 14.4994 10 14.5C10.945 14.5 11.8285 14.8533 12.5012 15.4555C12.8425 15.2987 13.168 15.1105 13.474 14.893C13.2846 13.99 13.4352 13.0488 13.897 12.25C14.358 11.4508 15.0978 10.8499 15.9745 10.5625C16.0092 10.1883 16.0092 9.8117 15.9745 9.4375C15.0975 9.15029 14.3574 8.54936 13.8962 7.75C13.4345 6.9512 13.2838 6.01003 13.4732 5.107C13.1673 4.88944 12.8417 4.70111 12.5005 4.5445C11.8132 5.1602 10.9228 5.50046 10 5.5C9.07698 5.50064 8.18625 5.16037 7.49875 4.5445C7.1576 4.70112 6.83192 4.88945 6.526 5.107C6.71542 6.01003 6.56479 6.9512 6.103 7.75C5.64203 8.54922 4.90224 9.15013 4.0255 9.4375C3.99081 9.8117 3.99081 10.1883 4.0255 10.5625C4.90252 10.8497 5.6426 11.4506 6.10375 12.25H6.103ZM10 12.25C9.40326 12.25 8.83097 12.0129 8.40901 11.591C7.98705 11.169 7.75 10.5967 7.75 10C7.75 9.40326 7.98705 8.83097 8.40901 8.40901C8.83097 7.98705 9.40326 7.75 10 7.75C10.5967 7.75 11.169 7.98705 11.591 8.40901C12.0129 8.83097 12.25 9.40326 12.25 10C12.25 10.5967 12.0129 11.169 11.591 11.591C11.169 12.0129 10.5967 12.25 10 12.25ZM10 10.75C10.1989 10.75 10.3897 10.671 10.5303 10.5303C10.671 10.3897 10.75 10.1989 10.75 10C10.75 9.80109 10.671 9.61032 10.5303 9.46967C10.3897 9.32902 10.1989 9.25 10 9.25C9.80109 9.25 9.61032 9.32902 9.46967 9.46967C9.32902 9.61032 9.25 9.80109 9.25 10C9.25 10.1989 9.32902 10.3897 9.46967 10.5303C9.61032 10.671 9.80109 10.75 10 10.75V10.75Z" fill="currentColor"/></svg>';
}
