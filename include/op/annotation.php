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
 * Opérations sur les annotation
 *
 * @package ploopi
 * @subpackage annotation
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

switch($ploopi_op)
{
    case 'annotation':
        if (empty($_GET['id_annotation'])) ploopi\system::kill();

        ploopi\annotation::display_refresh($_GET['id_annotation']);

        ploopi\system::kill();
    break;

    case 'annotation_taghistory':
        // Seulement les annotations des modules des espaces de l'utilisateur, quel
        // que soit le gabarit ; ['workspaces'] contient aussi les espaces auxquels il n'est pas rattaché
        $arrAnnoModules = array((int) _PLOOPI_MODULE_SYSTEM);
        foreach($_SESSION['ploopi']['workspaces'] as $arrAnnoEspace) if (!empty($arrAnnoEspace['adminlevel']) && !empty($arrAnnoEspace['modules'])) $arrAnnoModules = array_merge($arrAnnoModules, array_map('intval', $arrAnnoEspace['modules']));
        $strAnnoModules = implode(',', array_unique($arrAnnoModules));

        // Gabarit ploopi4 : fenêtre refondue, fermeture déléguée (js/annotation.js)
        if (ploopi\skin::get()->version() >= 4)
        {
            $skin = ploopi\skin::get();
            $tag = new ploopi\tag();
            if (empty($_GET['id_tag']) || !is_numeric($_GET['id_tag']) || !$tag->open($_GET['id_tag'])) ploopi\system::kill();

            $rs = ploopi\db::get()->query("
                SELECT      a.*,
                            o.script,
                            o.label as object_name,
                            m.label as module_name,
                            u.firstname,
                            u.lastname
                FROM        ploopi_annotation a
                INNER JOIN  ploopi_annotation_tag at ON at.id_annotation = a.id AND at.id_tag = ".((int) $_GET['id_tag'])."
                INNER JOIN  ploopi_module m ON a.id_module = m.id
                LEFT JOIN   ploopi_user u ON u.id = a.id_user
                LEFT JOIN   ploopi_mb_object o ON o.id = a.id_object AND o.id_module_type = m.id_module_type
                WHERE       (a.private = 0 OR a.id_user = ".((int) $_SESSION['ploopi']['userid']).")
                AND         a.id_module IN ({$strAnnoModules})
                ORDER BY    a.date_annotation DESC
            ");
            ?>
            <div class="p4-ui p4-anno-history">
                <div class="p4-anno-history-head">
                    <div>
                        <strong>#<?php echo ploopi\str::htmlentities($tag->fields['tag']); ?></strong>
                        <span>Annotations portant cette étiquette</span>
                    </div>
                    <button type="button" class="p4-btn p4-btn-ghost p4-btn-icon p4-btn-sm" data-p4-anno-close title="Fermer" aria-label="Fermer"><?php echo $skin->icon('x'); ?></button>
                </div>
                <ol class="p4-anno-history-list">
                    <?php
                    while ($fields = ploopi\db::get()->fetchrow($rs))
                    {
                        $ld = ploopi\date::timestamp2local($fields['date_annotation']);
                        $strLien = '';
                        if ($fields['id_record'] != '' && $fields['script'] != '')
                        {
                            $strLien = 'admin.php?ploopi_mainmenu=1&'.ploopi\mb_object::getscript($fields['script'], $fields['id_record'], $fields['id_module'], $fields['id_workspace']);
                        }
                        $strObjet = implode(' / ', array_filter(array((string) $fields['module_name'], (string) $fields['object_name'], (string) $fields['object_label']), 'strlen'));
                        ?>
                        <li>
                            <div class="p4-anno-history-meta">
                                <strong><?php echo ploopi\str::htmlentities(trim("{$fields['firstname']} {$fields['lastname']}")); ?></strong>
                                <span><?php echo ploopi\str::htmlentities("{$ld['date']} à ".substr($ld['time'], 0, 5)); ?></span>
                            </div>
                            <div class="p4-anno-text"><?php echo ploopi\str::make_links(ploopi\str::nl2br(ploopi\str::htmlentities($fields['content']))); ?></div>
                            <?php if ($strObjet != '') { ?>
                            <div class="p4-anno-history-object">
                                <?php echo $skin->icon('link'); ?>
                                <?php if ($strLien != '') { ?><a href="<?php echo ploopi\str::htmlentities($strLien); ?>"><?php echo ploopi\str::htmlentities($strObjet); ?></a><?php } else { ?><span><?php echo ploopi\str::htmlentities($strObjet); ?></span><?php } ?>
                            </div>
                            <?php } ?>
                        </li>
                        <?php
                    }
                    ?>
                </ol>
            </div>
            <?php
            ploopi\system::kill();
        }
        ?>
        <div class="ploopi_annotation_popup">
        <?php
        if (isset($_GET['id_tag']) && is_numeric($_GET['id_tag']))
        {
            $tag = new ploopi\tag();
            $tag->open($_GET['id_tag']);

            ?>
            <div style="padding:4px;">Le tag <b><?php echo ploopi\str::htmlentities($tag->fields['tag']); ; ?></b> a aussi été utilisé sur les annotation suivantes :</div>
            <div class="ploopi_annotation_popup_list">
            <?php

            $select =   "
                        SELECT      a.*,
                                    o.script,
                                    o.label as object_name,
                                    m.label as module_name

                        FROM        ploopi_annotation a

                        INNER JOIN  ploopi_annotation_tag at
                        ON          at.id_annotation = a.id
                        AND         at.id_tag = {$_GET['id_tag']}

                        INNER JOIN  ploopi_module m
                        ON          a.id_module = m.id

                        LEFT JOIN   ploopi_mb_object o ON o.id = a.id_object AND o.id_module_type = m.id_module_type

                        WHERE       (a.private = 0 OR a.id_user = ".((int) $_SESSION['ploopi']['userid']).")
                        AND         a.id_module IN ({$strAnnoModules})

                        ORDER BY    a.date_annotation DESC
                        ";

            $rs = ploopi\db::get()->query($select);

            while ($fields = ploopi\db::get()->fetchrow($rs))
            {
                $ld = ploopi\date::timestamp2local($fields['date_annotation']);
                ?>
                <div class="ploopi_annotation_row_<?php echo $numrow = (!isset($numrow) || $numrow == 2) ? 1 : 2; ?>" style="padding:4px;">
                    <div style="float:right;"><?php echo ploopi\str::htmlentities("le {$ld['date']} à {$ld['time']}"); ?></div>
                    <div style="font-weight:bold;"><?php echo ploopi\str::htmlentities("{$fields['title']}"); ?></div>
                    <div style="clear:both;padding-top:4px;"><?php echo ploopi\str::make_links(ploopi\str::nl2br(ploopi\str::htmlentities($fields['content']))); ?></div>
                    <?php
                    if ($fields['id_record'] != '')
                    {
                        $object_script = ploopi\mb_object::getscript($fields['script'], $fields['id_record'], $fields['id_module'], $fields['id_workspace']);
                        ?>
                        <div style="clear:both;padding-top:4px;text-align:right;"><a href="<?php echo ploopi\str::htmlentities("admin.php?ploopi_mainmenu=1&{$object_script}"); ?>"><?php echo ploopi\str::htmlentities("{$fields['module_name']} / {$fields['object_name']} / {$fields['object_label']}"); ?></a></div>
                        <?php
                    }
                    ?>
                </div>
                <?php
            }
            ?>
            </div>
            <?php
        }
        else echo "erreur";
        ?>
        <!--a style="display:block;line-height:1.2em;height:1.2em;" href="javascript:void(0);" onclick="javascript:ploopi.popup.hide();">Fermer</a-->
        <div style="padding:4px;text-align:right"><a href="javascript:void(0);" onclick="javascript:ploopi.popup.hide();">Fermer</a></div>
        </div>
        <?php
        ploopi\system::kill();
    break;

    case 'annotation_searchtags':
        if (!empty($_GET['tag']))
        {
            $select =   "
                        SELECT  t.id,
                                t.tag,
                                count(*) as c
                        FROM    ploopi_tag t,
                                ploopi_annotation_tag at
                        WHERE   t.tag LIKE '".ploopi\db::get()->addslashes($_GET['tag'])."%'
                        AND     t.id_user = {$_SESSION['ploopi']['userid']}
                        AND     t.id = at.id_tag
                        GROUP BY t.id
                        ORDER BY c DESC
                        ";

            $rs = ploopi\db::get()->query($select);
            $c=0;

            while ($fields = ploopi\db::get()->fetchrow($rs))
            {
                if ($c++) echo '|';
                echo ploopi\str::htmlentities("{$fields['tag']};{$fields['c']}");
            }
        }
        ploopi\system::kill();
    break;

    case 'annotation_delete':
        $annotation = new ploopi\annotation();

        if (!empty($_GET['ploopi_annotation_id']) && is_numeric($_GET['ploopi_annotation_id']) && $annotation->open($_GET['ploopi_annotation_id']) && $annotation->fields['id_user'] == $_SESSION['ploopi']['userid'])
        {
            $annotation->delete();
        }
    break;

    case 'annotation_save':
        if (!empty($_POST['id_annotation']) && is_string($_POST['id_annotation']) && isset($_SESSION['annotation'][$_POST['id_annotation']]['id_module']))
        {
            $annotation = new ploopi\annotation();
            $annotation->init_description();
            // Champs du formulaire seulement : ni clé primaire ni colonne imposée par le client
            if (isset($_POST['ploopi_annotation_content'])) $annotation->fields['content'] = (string) $_POST['ploopi_annotation_content'];
            $annotation->fields['private'] = empty($_POST['ploopi_annotation_private']) ? 0 : 1;

            $annotation->fields['id_object'] = $_SESSION['annotation'][$_POST['id_annotation']]['id_object'];
            $annotation->fields['id_record'] = $_SESSION['annotation'][$_POST['id_annotation']]['id_record'];
            $annotation->fields['object_label'] = $_SESSION['annotation'][$_POST['id_annotation']]['object_label'];

            if (isset($_POST['ploopi_annotationtags'])) $annotation->tags = $_POST['ploopi_annotationtags'];

            $annotation->fields['date_annotation'] = ploopi\date::createtimestamp();
            $annotation->setuwm();

            // Instance du bloc affiché, pas celle de la requête
            $intAnnoModule = (int) $_SESSION['annotation'][$_POST['id_annotation']]['id_module'];
            $annotation->fields['id_module'] = $intAnnoModule;
            if (!empty($_SESSION['ploopi']['modules'][$intAnnoModule])) $annotation->fields['id_module_type'] = $_SESSION['ploopi']['modules'][$intAnnoModule]['id_module_type'];
            $annotation->save();
            ?>
            <script type="text/javascript">
                window.parent.ploopi.annotations.display('<?php echo ploopi\str::htmlentities($_POST['id_annotation']); ?>');
            </script>
        <?php
        }
        ploopi\system::kill();
        //ploopi\ticket::send($annotation->fields['id_object'], $annotation->fields['id_record'], $annotation->fields['object_label'], $annotation->fields['title'], $annotation->fields['content']);
    break;

    case 'annotation_show':
        if (isset($_GET['object_id']))
        {
            if (isset($_SESSION['ploopi']['annotation']['show'][$_GET['object_id']])) ploopi\session::del(array('ploopi', 'annotation', 'show', $_GET['object_id']));
            else ploopi\session::set(array('ploopi', 'annotation', 'show', $_GET['object_id']), 1);
        }
    break;
}
