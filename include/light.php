<?php
/*
    Copyright (c) 2007-2018 Ovensia
    Contributors hold Copyright (c) to their code submissions.

    This file is part of Ploopi.

    Ploopi is free software; you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation; either version 2 of the License, or
    (at your option) any later version.

    Ploopi is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with Ploopi; if not, write to the Free Software
    Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
*/

/**
 * Point d'entrée permettant de charger une version allégée du template (light.tpl).
 * L'habillage général et les blocs ne sont pas affichés, uniquement le contenu du module.
 *
 * @package ploopi
 * @subpackage index
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */


if ($_SESSION['ploopi']['mode'] == 'backoffice')
{
    if ($_SESSION['ploopi']['connected'])
    {
        include_once './lib/template/template.php';

        self::$template_body = new \Template($_SESSION['ploopi']['template_path']);

        // Déclinaison du gabarit (ploopi4.1…) : sa palette, chargée après la feuille du gabarit
        if (!empty($_SESSION['ploopi']['template_palette'])) self::$template_body->assign_block_vars('template_palette', array('PATH' => $_SESSION['ploopi']['template_palette'].'?v='.urlencode(_PLOOPI_VERSION.','._PLOOPI_REVISION)));

        if (!file_exists("{$_SESSION['ploopi']['template_path']}/light.tpl") || ! is_readable("{$_SESSION['ploopi']['template_path']}/light.tpl")) {

            ploopi\system::kill(
                str_replace(
                    array('<FILE>', '<TEMPLATE>'),
                    array('light.tpl', $_SESSION['ploopi']['template_path']),
                    _PLOOPI_ERROR_TEMPLATE_FILE
                )
            );

        }

        self::$template_body->set_filenames(
            array(
                'body' => 'light.tpl'
            )
        );

        // PLOOPI JS
        self::$template_body->assign_block_vars('ploopi_js', array(
            'PATH' => './vendor/components/jquery/jquery.min.js?v='.urlencode(_PLOOPI_VERSION.','._PLOOPI_REVISION)
        ));

        self::$template_body->assign_block_vars('ploopi_js', array(
            'PATH' => './vendor/components/jqueryui/dist/jquery-ui.min.js?v='.urlencode(_PLOOPI_VERSION.','._PLOOPI_REVISION)
        ));


        self::$template_body->assign_block_vars('ploopi_js', array(
            'PATH' => './js/functions.pack.js?v='.urlencode(_PLOOPI_VERSION.','._PLOOPI_REVISION)
        ));

        $ploopi_additional_head = '';
        $ploopi_additional_javascript = '';

        // GET MODULE ADDITIONAL JS
        ob_start();
        include './include/javascript.php';
        if (file_exists("./modules/{$_SESSION['ploopi']['moduletype']}/include/javascript.php")) include "./modules/{$_SESSION['ploopi']['moduletype']}/include/javascript.php";
        $ploopi_additional_javascript = ob_get_contents();
        @ob_end_clean();

        include_once './include/op.php';

        ob_start();
        if (!empty($_SESSION['ploopi']['moduletype']))
        {
            // Module prêt (_<MODULE>_SESSION) : son écran s'exécute sans tenir le verrou de session
            ploopi\session::releasefor($_SESSION['ploopi']['moduletype']);

            $strControllerFile = "ploopi\\{$_SESSION['ploopi']['moduletype']}\\controller";
            if (ploopi\loader::classExists($strControllerFile)) {
                $strControllerFile::get()->dispatch();
            }
            else {
                // Rétrocompatibilité
                if ($_SESSION['ploopi']['action'] == 'admin')
                {
                    if (file_exists("./modules/{$_SESSION['ploopi']['moduletype']}/admin.php")) include_once "./modules/{$_SESSION['ploopi']['moduletype']}/admin.php";
                }
                else
                {
                    if (file_exists("./modules/{$_SESSION['ploopi']['moduletype']}/public.php")) include_once "./modules/{$_SESSION['ploopi']['moduletype']}/public.php";
                }
            }
        }
        $main_content = ob_get_contents();
        @ob_end_clean();

        // Préférences d'affichage (thème, densité) : gabarits qui les gèrent (ploopi4)
        list($strUserTheme, $strUserDensity) = ploopi\skin::getdisplayprefs();

        self::$template_body->assign_vars(array(
            'USER_THEME'            => $strUserTheme,
            'USER_DENSITY'          => $strUserDensity,
            'MODULE_TYPE'           => empty($_SESSION['ploopi']['moduletype']) ? '' : ploopi\str::htmlentities($_SESSION['ploopi']['moduletype']),
            'TEMPLATE_PATH'         => $_SESSION['ploopi']['template_path'],
            'ADDITIONAL_HEAD'       => $ploopi_additional_head,
            'ADDITIONAL_JAVASCRIPT' => $ploopi_additional_javascript,
            'CSP_NONCE'             => ploopi\csp::nonce(),
            'PAGE_CONTENT'          => $main_content
            )
        );

        self::$template_body->pparse('body');

    }
    else
    {
        include_once './include/op.php';
    }
}
else // frontoffice
{
    include_once './include/frontoffice.php';
}
