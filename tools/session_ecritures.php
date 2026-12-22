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

/**
 * Inventaire des écritures directes en session d'un module, avant de le déclarer prêt
 * (_<MODULE>_SESSION, cf. doc/sessions.md).
 *
 * Relève, ligne par ligne, ce qui écrit dans $_SESSION sans passer par
 * ploopi\session::set() / del() : affectation, unset(), [] =, .=, ++, référence
 * (&$_SESSION), tri ou array_push sur la session, $_SESSION passé par référence à
 * skin::create_tabs() / create_toolbar() / display_array() / display_treeview().
 * Commentaires et HTML hors PHP sont ignorés. Le même détecteur sert la suite
 * tests/52_session_modules.php, qui refuse toute écriture directe dans un module prêt.
 *
 * Pour un dossier de module (qui contient include/global.php), indique aussi s'il est
 * déclaré prêt et liste les opérations de son op.php qui ne portent pas son préfixe
 * (<module>_…) : elles s'exécutent en gardant le verrou de session.
 *
 * Usage, depuis la racine du dépôt :
 *   php tools/session_ecritures.php install/news2/files
 *   php tools/session_ecritures.php modules/monmodule modules/monmodule/admin.php
 *
 * Code de sortie : 0 sans écriture directe, 1 sinon, 2 pour un chemin introuvable.
 *
 * @package ploopi
 * @subpackage tools
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

/**
 * Écritures directes en session d'un source PHP
 *
 * @param string $strSource contenu du fichier
 * @return array numéros de ligne
 */
function session_ecritures($strSource)
{
    $arrLignes = array();
    $strCode = '';

    // Commentaires et HTML hors PHP neutralisés, numéros de ligne conservés
    foreach (token_get_all($strSource) as $mixJeton)
    {
        if (is_array($mixJeton) && in_array($mixJeton[0], array(T_COMMENT, T_DOC_COMMENT, T_INLINE_HTML), true)) $strCode .= str_repeat("\n", substr_count($mixJeton[1], "\n"));
        else $strCode .= is_array($mixJeton) ? $mixJeton[1] : $mixJeton;
    }

    $strCles = '(?:\s*\[(?:[^\[\]]|\[(?:[^\[\]]|\[[^\[\]]*\])*\])*\])*';
    $arrMotifs = array(
        '/\$_SESSION'.$strCles.'\s*(?:=(?![=>])|[-+.*\/%|&^]=|\?\?=|\+\+|--)/',
        '/(?:\+\+|--)\s*\$_SESSION\b/',
        '/\bunset\s*\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\$_SESSION\b/',
        '/(?<!&)&\s*\$_SESSION\b/',
        '/\b(?:array_(?:push|pop|shift|unshift|splice|walk)|sort|[ak]r?sort|u[ak]?sort|session_(?:unset|destroy|start|write_close|regenerate_id))\s*\(\s*(?:\$_SESSION\b|\))/',
        // Paramètres passés par référence aux méthodes de ploopi\skin, qui les corrigent (onglet choisi, colonnes, nœuds)
        '/\b(?:create_tabs|create_toolbar|display_array|display_treeview)\s*\(\s*(?:[^,;()]*,\s*)?\$_SESSION\b/'
    );

    foreach ($arrMotifs as $strMotif)
    {
        if (preg_match_all($strMotif, $strCode, $arrMatches, PREG_OFFSET_CAPTURE))
            foreach ($arrMatches[0] as $arrMatch) $arrLignes[] = substr_count($strCode, "\n", 0, $arrMatch[1]) + 1;
    }

    sort($arrLignes);
    return array_values(array_unique($arrLignes));
}

/**
 * Fichiers PHP d'un chemin (fichier seul ou dossier parcouru récursivement)
 *
 * @param string $strChemin fichier ou dossier
 * @return array chemins des fichiers .php, triés
 */
function session_ecritures_fichiers($strChemin)
{
    if (is_file($strChemin)) return array($strChemin);

    $arrFichiers = array();
    $objFichiers = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($strChemin, FilesystemIterator::SKIP_DOTS));
    foreach ($objFichiers as $objFichier) if (strtolower($objFichier->getExtension()) === 'php') $arrFichiers[] = $objFichier->getPathname();

    sort($arrFichiers);
    return $arrFichiers;
}

/**
 * Nom du module d'un dossier (install/<module>/files ou modules/<module>), '' sinon
 *
 * @param string $strDossier dossier
 * @return string
 */
function session_ecritures_module($strDossier)
{
    if (!is_dir($strDossier) || !file_exists($strDossier.'/include/global.php')) return '';

    $strReel = rtrim(str_replace('\\', '/', (string) realpath($strDossier)), '/');
    return basename($strReel) == 'files' ? basename(dirname($strReel)) : basename($strReel);
}

// Utilisé comme bibliothèque (tests/52_session_modules.php) : rien de plus
if (PHP_SAPI !== 'cli' || !isset($argv[0]) || realpath($argv[0]) !== realpath(__FILE__)) return;

if ($argc < 2)
{
    fwrite(STDERR, "Usage : php tools/session_ecritures.php <dossier ou fichier> [...]\n");
    exit(2);
}

$intTotal = 0;

foreach (array_slice($argv, 1) as $strChemin)
{
    if (!file_exists($strChemin))
    {
        fwrite(STDERR, "Chemin introuvable : {$strChemin}\n");
        exit(2);
    }

    $intChemin = 0;
    foreach (session_ecritures_fichiers($strChemin) as $strFichier)
    {
        $strSource = (string) file_get_contents($strFichier);
        $arrSource = preg_split('/\r?\n/', $strSource);

        foreach (session_ecritures($strSource) as $intLigne)
        {
            echo "{$strFichier}:{$intLigne}: ".trim(isset($arrSource[$intLigne - 1]) ? $arrSource[$intLigne - 1] : '')."\n";
            $intChemin++;
        }
    }

    $intTotal += $intChemin;

    // Dossier de module : déclaration et opérations sans préfixe
    if (($strModule = session_ecritures_module($strChemin)) !== '')
    {
        $strConstante = '_'.strtoupper($strModule).'_SESSION';
        $strGlobal = file_exists($strChemin.'/include/global.php') ? (string) file_get_contents($strChemin.'/include/global.php') : '';

        // Déclaration littérale (true), conditionnelle (expression : un écran garde le verrou) ou absente
        if (preg_match('/define\s*\(\s*[\'"]'.preg_quote($strConstante, '/').'[\'"]\s*,\s*true\s*\)/i', $strGlobal)) $strEtat = "déclaré prêt ({$strConstante})";
        elseif (preg_match('/define\s*\(\s*[\'"]'.preg_quote($strConstante, '/').'[\'"]\s*,\s*false\s*\)/i', $strGlobal)) $strEtat = "déclaré non prêt ({$strConstante} à false)";
        elseif (preg_match('/define\s*\(\s*[\'"]'.preg_quote($strConstante, '/').'[\'"]\s*,/i', $strGlobal)) $strEtat = "déclaré prêt sous condition ({$strConstante} : expression, vraie hors des écrans qui gardent le verrou)";
        else $strEtat = "non déclaré prêt ({$strConstante} absente)";

        echo "\nModule {$strModule} : {$intChemin} écriture(s) directe(s) ; {$strEtat}\n";

        if (file_exists($strChemin.'/op.php') && preg_match_all('/\bcase\s+[\'"]([A-Za-z0-9_.]+)[\'"]\s*:/', (string) file_get_contents($strChemin.'/op.php'), $arrOps))
        {
            $arrSansPrefixe = array_values(array_unique(array_filter($arrOps[1], function($strOp) use ($strModule) { return strpos($strOp, $strModule.'_') !== 0; })));
            if (!empty($arrSansPrefixe)) echo "Opérations de op.php sans le préfixe {$strModule}_ (verrou gardé ; cas de switch internes possibles) : ".implode(', ', $arrSansPrefixe)."\n";
        }
    }
}

echo "\n".($intTotal ? "{$intTotal} écriture(s) directe(s) à convertir (cf. doc/sessions.md)." : 'Aucune écriture directe en session.')."\n";
exit($intTotal ? 1 : 0);
