<?php
/* Copyright (C) 2021-2023 EVARISK <technique@evarisk.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    lib/digiriskdolibarr.lib.php
 * \ingroup digiriskdolibarr
 * \brief   Library files with common functions for admin conf
 */

/**
 * Return the tuto image illustrating a configuration setting
 *
 * Images live in img/config_tuto/<page>/<slug>.png and are optional: a missing file
 * renders an empty cell instead of a broken image. A <slug>.mp4 next to the image is a
 * short animation, that Saturne plays when the thumbnail is clicked (Evarisk/Saturne#2084).
 * With an older Saturne, the image alone shows, enlarged by digiriskdolibarr_tuto_overlay().
 *
 * @param  string $page Configuration page the image belongs to (sub directory name)
 * @param  string $slug Image name, without its .png extension
 * @param  string $alt  Alternative text, usually the setting label
 * @return string       HTML of the thumbnail, empty string when the image does not exist
 */
function digiriskdolibarr_tuto_image(string $page, string $slug, string $alt = ''): string
{
    if (function_exists('saturne_tuto_media')) {
        return saturne_tuto_media('digiriskdolibarr', $page, $slug, $alt);
    }

    $file = '/digiriskdolibarr/img/config_tuto/' . $page . '/' . $slug . '.png';

    if (!dol_is_file(dol_buildpath($file, 0))) {
        return '';
    }

    return '<img class="config-tuto" loading="lazy" src="' . dol_buildpath($file, 1) . '" alt="' . dol_escape_htmltag($alt) . '">';
}

/**
 * Return a help button playing a tutorial animation of Digirisk
 *
 * The animation is img/config_tuto/<page>/<slug>.mp4, its first frame <slug>.png. Empty without
 * the animation, and with a Saturne older than Evarisk/Saturne#2084 that cannot play it.
 *
 * @param  string $page  Sub directory of img/config_tuto
 * @param  string $slug  File name, without its extension
 * @param  string $label Text of the button, Saturne's "Watch the animation" when empty
 * @return string        HTML of the button, empty string when it cannot play
 */
function digiriskdolibarr_tuto_button(string $page, string $slug, string $label = ''): string
{
    if (!function_exists('saturne_tuto_button')) {
        return '';
    }

    return saturne_tuto_button('digiriskdolibarr', $page, $slug, $label);
}

/**
 * Print the styles and scripts displaying a tuto image full size when clicked
 *
 * Safe to call several times: only the first call prints something. Nothing to print with a
 * Saturne that plays the tutorials itself (js/modules/tuto.js, Evarisk/Saturne#2084).
 *
 * @return void
 */
function digiriskdolibarr_tuto_overlay()
{
    static $printed = false;

    if ($printed || function_exists('saturne_tuto_media')) {
        return;
    }
    $printed = true;

    print '<style>
.config-tuto { width: 150px; max-width: 100%; border: 1px solid #ddd; border-radius: 4px; cursor: zoom-in; vertical-align: middle; }
.config-tuto-overlay { display: none; position: fixed; inset: 0; z-index: 1200; background: rgba(0, 0, 0, .7); cursor: zoom-out; }
.config-tuto-overlay.opened { display: flex; align-items: center; justify-content: center; }
.config-tuto-overlay img { max-width: 90vw; max-height: 90vh; border-radius: 4px; box-shadow: 0 4px 24px rgba(0, 0, 0, .5); }
</style>';

    print '<div class="config-tuto-overlay"><img src="" alt=""></div>';

    print '<script>
jQuery(document).ready(function() {
    var overlay = jQuery(".config-tuto-overlay");

    jQuery(".config-tuto").on("click", function() {
        overlay.find("img").attr("src", jQuery(this).attr("src")).attr("alt", jQuery(this).attr("alt"));
        overlay.addClass("opened");
    });

    overlay.on("click", function() {
        overlay.removeClass("opened");
    });

    jQuery(document).on("keydown", function(event) {
        if (event.key === "Escape") {
            overlay.removeClass("opened");
        }
    });
});
</script>';
}

/**
 * Refuse the action sent to a setup page by a user allowed to read the settings but not to change them.
 *
 * The actions of the setup pages all write a setting: a reader is told why instead of saving or of
 * nothing happening. Saturne already shows him the switches disabled and the read-only notice.
 *
 * @param  string   $action            Action sent to the page
 * @param  int      $permissionToWrite Result of saturne_check_admin_write_access()
 * @param  string[] $otherRightActions Actions of the page checked against another right, left to that check
 * @return string                      Action to run, empty when refused
 */
function digiriskdolibarr_check_admin_write_action(string $action, int $permissionToWrite, array $otherRightActions = []): string
{
    global $langs;

    if ($action === '' || $permissionToWrite || in_array($action, $otherRightActions, true)) {
        return $action;
    }

    setEventMessages($langs->trans('ReadOnlyAdminAccessMessage'), [], 'errors');

    return '';
}

/**
 * Read the date posted by a Form::selectDate() field, as the company data constants store it
 *
 * Read from the day, month and year fields: the text one follows the date format of the user.
 *
 * @param  string $fieldName Prefix given to selectDate()
 * @return string            Date as Y-m-d, empty when the field is cleared
 */
function digiriskdolibarr_get_posted_date(string $fieldName): string
{
    $day   = GETPOSTINT($fieldName . 'day');
    $month = GETPOSTINT($fieldName . 'month');
    $year  = GETPOSTINT($fieldName . 'year');

    return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : '';
}

/**
 * Prepare admin pages header
 *
 * @return array
 */
function digiriskdolibarr_admin_prepare_head(): array
{
    // Global variables definitions
    global $conf, $langs;

    // Load translation files required by the page
    saturne_load_langs();

    // Initialize values
    $h    = 0;
    $head = [];

    if (!getDolGlobalInt('DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_MENU_HIDDEN') || !getDolGlobalInt('DIGIRISKDOLIBARR_RISKENVIRONMENTAL_MENU_HIDDEN')) {
        $head[$h][0] = dol_buildpath('/digiriskdolibarr/admin/config/riskassessmentdocument.php', 1);
        $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-exclamation-triangle pictofixedwidth"></i>' . $langs->trans('RiskAssessmentDocument') : '<i class="fas fa-exclamation-triangle"></i>';
        $head[$h][2] = 'riskassessmentdocument';
        $h++;
    }

    $head[$h][0] = dol_buildpath('/digiriskdolibarr/admin/config/digiriskelement.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-network-wired pictofixedwidth"></i>' . $langs->trans('Organization') : '<i class="fas fa-network-wired"></i>';
    $head[$h][2] = 'digiriskelement';
    $h++;

    $head[$h][0] = dol_buildpath('/digiriskdolibarr/admin/config/actionplan.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-columns pictofixedwidth"></i>' . $langs->trans('ActionPlan') : '<i class="fas fa-columns"></i>';
    $head[$h][2] = 'actionplan';
    $h++;

    $head[$h][0] = dol_buildpath('/digiriskdolibarr/admin/config/ticket_kanban.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-th-large pictofixedwidth"></i>' . $langs->trans('TicketKanban') : '<i class="fas fa-th-large"></i>';
    $head[$h][2] = 'ticket_kanban';
    $h++;

    if (!getDolGlobalInt('DIGIRISKDOLIBARR_PREVENTIONPLAN_MENU_HIDDEN')) {
        $head[$h][0] = dol_buildpath('/digiriskdolibarr/admin/config/preventionplan.php', 1);
        $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-info pictofixedwidth"></i>' . $langs->trans('PreventionPlan') : '<i class="fas fa-info"></i>';
        $head[$h][2] = 'preventionplan';
        $h++;
    }

    if (!getDolGlobalInt('DIGIRISKDOLIBARR_FIREPERMIT_MENU_HIDDEN')) {
        $head[$h][0] = dol_buildpath('/digiriskdolibarr/admin/config/firepermit.php', 1);
        $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-fire-alt pictofixedwidth"></i>' . $langs->trans('FirePermit') : '<i class="fas fa-fire-alt"></i>';
        $head[$h][2] = 'firepermit';
        $h++;
    }

    if (!getDolGlobalInt('DIGIRISKDOLIBARR_ACCIDENT_MENU_HIDDEN') || !getDolGlobalInt('DIGIRISKDOLIBARR_ACCIDENTINVESTIGATION_MENU_HIDDEN')) {
        $head[$h][0] = dol_buildpath('/digiriskdolibarr/admin/config/accident.php', 1);
        $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-user-injured pictofixedwidth"></i>' . $langs->trans('Accident') : '<i class="fas fa-user-injured"></i>';
        $head[$h][2] = 'accident';
        $h++;
    }

    $head[$h][0] = dol_buildpath('/digiriskdolibarr/admin/config/meteovigilance.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-cloud-sun-rain pictofixedwidth"></i>' . $langs->trans('MeteoVigilance') : '<i class="fas fa-cloud-sun-rain"></i>';
    $head[$h][2] = 'meteovigilance';
    $h++;

    $head[$h][0] = dol_buildpath('/digiriskdolibarr/admin/ticket/ticket.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fa fa-ticket-alt pictofixedwidth"></i>' . $langs->trans('WHSRegister') : '<i class="fas fa-ticket-alt"></i>';
    $head[$h][2] = 'ticket';
    $h++;

    $head[$h][0] = dol_buildpath('/digiriskdolibarr/admin/config/digiai.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fa fa-magic pictofixedwidth"></i>' . $langs->trans('DigiAI') : '<i class="fas fa-magic"></i>';
    $head[$h][2] = 'digiai';
    $h++;

    $head[$h][0] = dol_buildpath('/digiriskdolibarr/admin/config/product.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-cube pictofixedwidth"></i>' . $langs->trans('Product') : '<i class="fas fa-cube"></i>';
    $head[$h][2] = 'product';
    $h++;

    $head[$h][0] = dol_buildpath('/digiriskdolibarr/admin/event.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-calendar-alt pictofixedwidth"></i>' . $langs->trans('Events') : '<i class="fas fa-calendar-alt"></i>';
    $head[$h][2] = 'event';
    $h++;

    $head[$h][0] = dol_buildpath('/saturne/admin/pwa.php', 1). '?module_name=DigiriskDolibarr&start_url=' . dol_buildpath('/digiriskdolibarr/public/ticket/create_ticket.php', 3);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-mobile pictofixedwidth"></i>' . $langs->trans('PWA') : '<i class="fas fa-mobile"></i>';
    $head[$h][2] = 'pwa';
    $h++;

    $head[$h][0] = dol_buildpath('/saturne/admin/documents.php?module_name=DigiriskDolibarr', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-file-alt pictofixedwidth"></i>' . $langs->trans('YourDocuments') : '<i class="fas fa-file-alt"></i>';
    $head[$h][2] = 'documents';
    $h++;

    $head[$h][0] = dol_buildpath('/digiriskdolibarr/admin/setup.php', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fas fa-cog pictofixedwidth"></i>' . $langs->trans('ModuleSettings') : '<i class="fas fa-cog"></i>';
    $head[$h][2] = 'settings';
    $h++;

    $head[$h][0] = dol_buildpath('/saturne/admin/about.php?module_name=DigiriskDolibarr', 1);
    $head[$h][1] = $conf->browser->layout != 'phone' ? '<i class="fab fa-readme pictofixedwidth"></i>' . $langs->trans('About') : '<i class="fab fa-readme"></i>';
    $head[$h][2] = 'about';
    $h++;

    complete_head_from_modules($conf, $langs, null, $head, $h, 'digiriskdolibarr');

    complete_head_from_modules($conf, $langs, null, $head, $h, 'digiriskdolibarr@digiriskdolibarr', 'remove');

    // One tab per group, as on the company card (#5960); the settings, documents, PWA and about tabs go in the
    // group that Saturne gives every module
    return saturne_admin_head_set_groups($head, [
        'evaluation' => [
            'label' => $langs->trans('TabGroupEvaluation'),
            'picto' => 'fas fa-clipboard-list',
            'tabs'  => ['riskassessmentdocument', 'digiriskelement', 'actionplan', 'digiai', 'product'],
        ],
        'followUp' => [
            'label' => $langs->trans('TabGroupFollowUp'),
            'picto' => 'fas fa-clipboard-check',
            'tabs'  => ['ticket', 'ticket_kanban', 'accident', 'event'],
        ],
        'prevention' => [
            'label' => $langs->trans('TabGroupPrevention'),
            'picto' => 'fas fa-hard-hat',
            'tabs'  => ['preventionplan', 'firepermit', 'meteovigilance'],
        ],
    ]);
}
