/**
 * supervision-sections.js — Rubriques de la page Supervision.
 *
 * Une seule rubrique (.sup-panel) est affichée à la fois ; le sommaire (.sup-nav) et l'adresse
 * (#reglages, ou l'identifiant d'un élément : #rpi-devices-section) choisissent laquelle.
 * Chargé juste après les rubriques, sans defer : la page ne s'affiche pas en entier avant le tri.
 * Sans ce script, toutes les rubriques restent visibles et le sommaire y renvoie.
 */
(function () {
    'use strict';

    var nav = document.querySelector('.sup-nav');
    var panels = Array.prototype.slice.call(document.querySelectorAll('.sup-panel'));
    if (!nav || panels.length === 0) return;

    function target() {
        var id = '';
        try { id = decodeURIComponent(window.location.hash.slice(1)); } catch (e) { /* adresse mal formée */ }
        return id ? document.getElementById(id) : null;
    }

    function show(panel) {
        panels.forEach(function (p) { p.hidden = p !== panel; });
        nav.querySelectorAll('a').forEach(function (a) {
            if (a.getAttribute('href') === '#' + panel.id) a.setAttribute('aria-current', 'true');
            else a.removeAttribute('aria-current');
        });
    }

    function sync() {
        var el = target();
        var panel = el ? el.closest('.sup-panel') : null;
        // Ancre hors des rubriques (« Aller au contenu ») : la rubrique affichée ne change pas.
        if (el && !panel) return;
        show(panel || panels[0]);
        if (panel && el !== panel) el.scrollIntoView({ block: 'start' });
    }

    nav.addEventListener('click', function (e) {
        var link = e.target.closest('a');
        if (!link || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
        e.preventDefault(); // la rubrique change sous le sommaire : inutile de faire défiler
        if (link.getAttribute('href') !== window.location.hash) {
            window.history.pushState(null, '', link.getAttribute('href'));
        }
        sync();
    });
    window.addEventListener('popstate', sync);
    window.addEventListener('hashchange', sync);
    // Styles et polices déplacent la page pendant le chargement : se replacer sur la cible à la fin.
    window.addEventListener('load', function () { if (target()) sync(); });

    // Une page de test affichée dans le menu ne doit pas rester cachée dans un volet fermé.
    document.addEventListener('DOMContentLoaded', function () {
        var state = window.NAV_PAGES_STATE || {};
        document.querySelectorAll('.sup-test-pages').forEach(function (details) {
            details.open = Array.prototype.some.call(details.querySelectorAll('.page-nav-cb'), function (cb) {
                return !!state[cb.getAttribute('data-page-key')];
            });
        });
    });

    sync();
})();
