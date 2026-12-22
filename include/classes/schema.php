<?php
/*
    Copyright (c) 2007-2026 Ovensia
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

namespace ploopi;

/**
 * Migration des tables existantes, y compris celles des modules métiers.
 * @package ploopi
 * @subpackage database
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */
abstract class schema
{
    /** Convertit les tables de la base courante ; une reprise ignore les tables déjà converties. */
    public static function innodb()
    {
        $objDb = db::get();
        $resTables = $objDb->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND ENGINE <> 'InnoDB' ORDER BY TABLE_NAME");
        if (!$resTables) throw new \RuntimeException('Impossible de lire les moteurs de stockage.');
        $arrTables = $objDb->getarray($resTables);
        $arrConverted = array();
        foreach ($arrTables as $arrTable)
        {
            $strName = $arrTable['TABLE_NAME'];
            $strQuoted = str_replace('`', '``', $strName);
            if (is_null($objDb->query("ALTER TABLE `{$strQuoted}` ENGINE=InnoDB, ROW_FORMAT=DYNAMIC")))
                throw new \RuntimeException("Conversion InnoDB impossible pour {$strName}. La version n'a pas été avancée ; corriger l'erreur puis reprendre la mise à jour.");
            $arrConverted[] = $strName;
        }
        return $arrConverted;
    }

    /** Ajoute un index absent ; sans effet à la reprise d'une mise à jour interrompue. */
    public static function index($strTable, $strIndex, $strColumns)
    {
        $objDb = db::get();
        $resIndex = $objDb->query("SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '".$objDb->addslashes($strTable)."' AND INDEX_NAME = '".$objDb->addslashes($strIndex)."'");
        if (!$resIndex) throw new \RuntimeException('Impossible de lire les index.');
        if ($objDb->numrows($resIndex)) return false;
        if (is_null($objDb->query('ALTER TABLE `'.str_replace('`', '``', $strTable).'` ADD INDEX `'.str_replace('`', '``', $strIndex).'` ('.$strColumns.')')))
            throw new \RuntimeException("Index {$strIndex} impossible à créer sur {$strTable}. La version n'a pas été avancée ; corriger l'erreur puis reprendre la mise à jour.");
        return true;
    }

    /** Ajoute une colonne absente ; sans effet à la reprise d'une mise à jour interrompue. */
    public static function column($strTable, $strColumn, $strDefinition)
    {
        $objDb = db::get();
        $resColumn = $objDb->query("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '".$objDb->addslashes($strTable)."' AND COLUMN_NAME = '".$objDb->addslashes($strColumn)."'");
        if (!$resColumn) throw new \RuntimeException('Impossible de lire les colonnes.');
        if ($objDb->numrows($resColumn)) return false;
        if (is_null($objDb->query('ALTER TABLE `'.str_replace('`', '``', $strTable).'` ADD `'.str_replace('`', '``', $strColumn).'` '.$strDefinition)))
            throw new \RuntimeException("Colonne {$strColumn} impossible à créer sur {$strTable}. La version n'a pas été avancée ; corriger l'erreur puis reprendre la mise à jour.");
        return true;
    }

    /**
     * Table visée par une requête de migration (ALTER, UPDATE, INSERT, REPLACE, DELETE,
     * DROP, TRUNCATE, RENAME, CREATE INDEX … ON), ou null.
     */
    public static function cible($strQuery)
    {
        $strQuery = preg_replace('@^(\s*(--[^\n]*|#[^\n]*|/\*.*?\*/))*\s*@s', '', $strQuery);
        $arrMatches = array();
        if (preg_match('@^(?:ALTER\s+(?:IGNORE\s+)?TABLE|UPDATE(?:\s+LOW_PRIORITY)?(?:\s+IGNORE)?|(?:INSERT|REPLACE)(?:\s+(?:LOW_PRIORITY|DELAYED|HIGH_PRIORITY|IGNORE))*(?:\s+INTO)?|DELETE(?:\s+(?:LOW_PRIORITY|QUICK|IGNORE))*\s+FROM|DROP\s+TABLE(?:\s+IF\s+EXISTS)?|TRUNCATE(?:\s+TABLE)?|RENAME\s+TABLE|CREATE\s+(?:UNIQUE\s+|FULLTEXT\s+)?INDEX\s+\S+\s+ON)\s+`?([A-Za-z0-9_]+)`?@i', $strQuery, $arrMatches))
            return $arrMatches[1];
        return null;
    }

    /**
     * Requête sans objet : elle vise une table absente d'un module jamais installé sur
     * cette base. Les scripts du socle 1.9.7.x retouchent les tables de tous les modules
     * livrés (booking, forms, webedit…), qu'ils soient installés ou non.
     */
    public static function sansobjet($strQuery, $arrModules, $arrTables)
    {
        $strTable = self::cible($strQuery);
        if (is_null($strTable) || in_array(strtolower($strTable), $arrTables, true)) return false;
        $arrMatches = array();
        if (!preg_match('@^ploopi_mod_([a-z0-9]+)_@i', $strTable, $arrMatches)) return false;
        return !in_array(strtolower($arrMatches[1]), $arrModules, true);
    }

    /**
     * Erreur « déjà appliqué » : colonne, index ou table déjà présents, ligne déjà
     * insérée. Les branches 1.9.6.x et 1.9.7.x ont porté en parallèle une partie des
     * mêmes changements ; une base 1.9.6 qui les enchaîne les rencontre deux fois.
     */
    public static function dejaapplique($intErrno, $strQuery)
    {
        if (in_array((int) $intErrno, array(1050, 1060, 1061), true)) return true;
        return (int) $intErrno === 1062 && preg_match('@^\s*(INSERT|REPLACE)\b@i', $strQuery);
    }

    /**
     * Applique une étape de mise à jour, sans masquer une conversion ou une requête échouée.
     *
     * Seules sont écartées, et décomptées dans le retour, les requêtes sans objet (table
     * d'un module non installé, @see sansobjet()) et celles déjà appliquées
     * (@see dejaapplique()) ; toute autre erreur interrompt la mise à jour.
     *
     * @return array ('sansobjet' => nombre, 'dejaapplique' => liste des requêtes)
     */
    public static function upgrade($strFile, $strVersion)
    {
        if (!is_readable($strFile)) throw new \RuntimeException('Fichier de migration illisible.');
        if ($strVersion === '2.1.0')
        {
            set_time_limit(0);
            self::innodb();
            // Purge du journal par le cron : sans index, chaque passage parcourt toute la table.
            self::index('ploopi_log', 'ts', 'ts');
        }
        if ($strVersion === '2.3.0')
        {
            // Authentification déléguée à un SSO : ajouts rejouables, MySQL n'acceptant pas ADD COLUMN IF NOT EXISTS
            self::column('ploopi_user', 'sso_uid', "VARCHAR(255) NOT NULL DEFAULT ''");
            self::column('ploopi_user', 'sso_rattachement', "VARCHAR(64) NOT NULL DEFAULT ''");
            self::index('ploopi_user', 'sso_uid', '`sso_uid`');
            // Purge du journal des actions par le cron (system_actionlog_retention)
            self::index('ploopi_user_action_log', 'timestp', '`timestp`');
        }
        if ($strVersion === '2.3.1')
        {
            // Portail auquel le compte est lié : clé d'appariement (portail, identifiant)
            self::column('ploopi_user', 'sso_provider', "VARCHAR(64) NOT NULL DEFAULT ''");
            // Un seul portail déclaré : les comptes SSO déjà créés lui sont liés d'office
            if (($strPortail = auth::ssodefaultportal()) !== '')
                db::get()->query("UPDATE ploopi_user SET sso_provider = '".db::get()->addslashes($strPortail)."' WHERE sso_provider = '' AND sso_uid <> ''");
        }
        $strSql = file_get_contents($strFile);
        $arrQueries = db::split_sql($strSql);
        // Un découpage en échec (limite PCRE) rendrait un tableau vide : ne pas avancer la version sans rien avoir exécuté.
        if (preg_last_error() !== PREG_NO_ERROR || (!$arrQueries && trim($strSql) !== ''))
            throw new \RuntimeException('Découpage du fichier de migration impossible. La version n\'a pas été avancée.');

        $objDb = db::get();
        $resModules = $objDb->query('SELECT LOWER(label) AS label FROM ploopi_module_type');
        $resTables = $objDb->query('SELECT LOWER(TABLE_NAME) AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()');
        if (!$resModules || !$resTables) throw new \RuntimeException('Impossible de lire les modules installés ou les tables.');
        $arrModules = array_column($objDb->getarray($resModules), 'label');
        $arrTables = array_column($objDb->getarray($resTables), 'name');

        $arrRapport = array('sansobjet' => 0, 'dejaapplique' => array());
        foreach ($arrQueries as $strQuery)
        {
            if (trim($strQuery) === '') continue;
            if (self::sansobjet($strQuery, $arrModules, $arrTables)) { $arrRapport['sansobjet']++; continue; }

            // L'avertissement de db::query() n'a pas lieu d'être pour une erreur tolérée ;
            // il est restitué pour toute autre erreur.
            $arrAvertissement = null;
            set_error_handler(function ($intNo, $strMessage) use (&$arrAvertissement) { $arrAvertissement = array($intNo, $strMessage); return true; }, E_USER_WARNING);
            try { $res = $objDb->query($strQuery); }
            finally { restore_error_handler(); }

            if (!is_null($res)) continue;
            if (self::dejaapplique($objDb->get_last_errorno(), $strQuery))
            {
                $arrRapport['dejaapplique'][] = trim(preg_replace('@\s+@', ' ', $strQuery));
                continue;
            }
            if ($arrAvertissement) trigger_error($arrAvertissement[1], E_USER_WARNING);
            throw new \RuntimeException('Échec SQL pendant la migration. La mise à jour doit être reprise après correction.');
        }
        return $arrRapport;
    }
}
