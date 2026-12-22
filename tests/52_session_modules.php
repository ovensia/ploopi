<?php
/*    Copyright (c) 2007-2018 Ovensia    Contributors hold Copyright (c) to their code submissions.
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
    Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  0211-1301  USA*/

/**


/**
 * Sessions, étape 2 : écritures par API et libération anticipée du verrou.
 *
 * - ploopi\session::set() / del() / get() / local() ;
 * - sources des modules déclarés prêts (_<MODULE>_SESSION) : aucune écriture directe dans
 *   $_SESSION ;
 * - sur un serveur à plusieurs processus : l'opération d'un module prêt ne retient pas les
 *   autres requêtes de la session, ses écritures sont reportées en fin de requête sans
 *   écraser celles d'une requête simultanée, une écriture directe est reportée aussi.
 *
 * @package ploopi
 * @subpackage tests
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

require __DIR__.'/bootstrap.php';

// Détecteur partagé avec l'outil d'inventaire des modules à mettre à niveau
require_once PLOOPI_ROOT.'/tools/session_ecritures.php';

T::section('Détection des écritures directes (contrôle de la suite)');

$arrCas = array(
    '$_SESSION[\'a\'][$b[1]] = 1;'                      => true,
    '$_SESSION[\'a\'][] = 1;'                           => true,
    '$_SESSION[\'a\'] .= \'x\';'                        => true,
    '$_SESSION[\'a\'][\'n\']++;'                        => true,
    '$_SESSION[\'a\'] ??= array();'                     => true,
    'unset($x, $_SESSION[\'a\']);'                      => true,
    '$r = &$_SESSION[\'a\'];'                           => true,
    'foreach ($_SESSION[\'a\'] as &$v) {}'              => false,
    'sort($_SESSION[\'a\']);'                           => true,
    'session_write_close();'                            => true,
    'if ($_SESSION[\'a\'] == 1 && $_SESSION[\'b\']) {}'  => false,
    'if ($_SESSION[\'a\'] === $b) {}'                   => false,
    '$x = array($_SESSION[\'a\'] => 1);'                => false,
    '$x = $_SESSION[\'a\'][\'b\'];'                     => false,
    '// $_SESSION[\'a\'] = 1;'                          => false,
    'ploopi\session::set(array(\'a\'), $_SESSION[\'b\']);' => false,
    'if (isset($_SESSION[\'a\']) && $c = 1) {}'         => false,
    'echo $skin->create_tabs($tabs, $_SESSION[\'a\']);'  => true,
    'echo $skin->create_toolbar($t, $_SESSION[\'a\']);'  => true,
    '$skin->display_array($_SESSION[\'c\'], $v);'        => true,
    'echo $skin->create_tabs($tabs, $strSel);'           => false,
    '$skin->display_array($c, $v, \'id\', array(\'limit\' => $_SESSION[\'n\']));' => false
);

foreach ($arrCas as $strCas => $booAttendu)
    T::eq(($booAttendu ? 'refusé : ' : 'admis : ').$strCas, $booAttendu, !empty(session_ecritures('<?php '.$strCas)));

T::section('Modules prêts (_<MODULE>_SESSION) : aucune écriture directe en session');

$arrPrets = array();
foreach (array_merge(glob(PLOOPI_ROOT.'/install/*/files/include/global.php'), array(PLOOPI_ROOT.'/modules/system/include/global.php')) as $strGlobal)
{
    $strRacineModule = dirname(dirname($strGlobal));
    $strModule = basename($strRacineModule) == 'files' ? basename(dirname($strRacineModule)) : basename($strRacineModule);

    if (!preg_match('/define\s*\(\s*[\'"]_'.preg_quote(strtoupper($strModule), '/').'_SESSION[\'"]\s*,\s*true\s*\)/i', (string) file_get_contents($strGlobal))) continue;

    $arrPrets[] = $strModule;
    $arrFautes = array();

    $objFichiers = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($strRacineModule, FilesystemIterator::SKIP_DOTS));
    foreach ($objFichiers as $objFichier)
    {
        if (strtolower($objFichier->getExtension()) !== 'php') continue;
        foreach (session_ecritures((string) file_get_contents($objFichier->getPathname())) as $intLigne) $arrFautes[] = substr($objFichier->getPathname(), strlen($strRacineModule) + 1).':'.$intLigne;
    }

    T::vrai("module {$strModule} : écritures par ploopi\\session::set() / del() / local()", empty($arrFautes), implode(', ', array_slice($arrFautes, 0, 8)));
}

foreach (array('doc', 'news2', 'nanogallery', 'dbreport', 'wiki', 'planning', 'directory', 'booking', 'forms', 'webedit', 'system') as $strModule) T::vrai("le module {$strModule} est déclaré prêt", in_array($strModule, $arrPrets, true), implode(', ', $arrPrets));

T::section('ploopi\session::set() / get() / del() / local()');

amorcer_socle();

$_SESSION = array('a' => array('b' => 1));
T::vrai('set() crée les branches absentes', ploopi\session::set(array('x', 5, 'y'), 'v') && $_SESSION['x'][5]['y'] === 'v');
T::vrai('set() remplace une valeur en un bloc', ploopi\session::set(array('a', 'b'), array('c' => 2)) && $_SESSION['a'] === array('b' => array('c' => 2)));
T::vrai('set() accepte une clé de premier niveau', ploopi\session::set('seul', 3) && $_SESSION['seul'] === 3);
T::vrai('set() remplace un scalaire traversé par une branche', ploopi\session::set(array('seul', 'k'), 1) && $_SESSION['seul'] === array('k' => 1));
T::vrai('set() refuse une clé non scalaire', ploopi\session::set(array('a', array()), 1) === false && ploopi\session::set(array(), 1) === false);
T::eq('get() lit un chemin', 2, ploopi\session::get(array('a', 'b', 'c')));
T::eq('get() rend la valeur par défaut d\'un chemin absent', 'défaut', ploopi\session::get(array('a', 'z', 'c'), 'défaut'));
T::vrai('get() distingue null de l\'absence', ploopi\session::set('nul', null) && ploopi\session::get('nul', 'défaut') === null);
T::vrai('del() supprime la clé', ploopi\session::del(array('a', 'b', 'c')) && $_SESSION['a'] === array('b' => array()));
T::vrai('del() ignore une branche absente', ploopi\session::del(array('absent', 'b')) && !isset($_SESSION['absent']));
T::vrai('local() range la valeur dans $_SESSION', ploopi\session::local(array('l', 1), array(4)) && $_SESSION['l'][1] === array(4));
ploopi\session::setflag('drapeau52', 'v');
T::vrai('setflag() pose le drapeau une fois', $_SESSION['flags']['drapeau52']['v'] === 1 && ploopi\session::setflag('drapeau52', 'v') === false);
T::vrai('flush() ne fait rien sans session refermée', ploopi\session::flush() === false);
$_SESSION = array();

exiger_instance();

T::section('Module prêt : verrou rendu, écritures reportées (serveur à plusieurs processus)');

/**
 * Le serveur de l'instance sert une requête à la fois : deux requêtes simultanées n'y
 * prouvent rien. Un second serveur, à plusieurs processus, sert la même instance.
 */
$strDir52 = PLOOPI_ROOT.'/modules/ses52';
$strSessions52 = sys_get_temp_dir().'/ses52_sessions_'.getmypid();
$intPort52 = 0;
$rscServeur52 = null;

/** Arrêt du serveur et retrait du module jetable, quoi qu'il arrive */
function session52_nettoyer()
{
    global $rscServeur52, $strDir52, $strSessions52, $strBase52Instance;

    if (is_resource($rscServeur52))
    {
        $arrEtat = proc_get_status($rscServeur52);
        if (!empty($arrEtat['pid'])) { @exec('pkill -P '.(int) $arrEtat['pid'].' 2>/dev/null'); @posix_kill($arrEtat['pid'], 15); }
        @proc_terminate($rscServeur52);
        @proc_close($rscServeur52);
        $rscServeur52 = null;
    }

    if (!empty($strBase52Instance)) $GLOBALS['ploopi_tests_config']['base_url'] = $strBase52Instance;

    db()->query("DELETE FROM ploopi_module_workspace WHERE id_module IN (SELECT id FROM ploopi_module WHERE label='ses52')");
    db()->query("DELETE FROM ploopi_module WHERE label='ses52'");
    db()->query("DELETE FROM ploopi_module_type WHERE label='ses52'");
    @unlink($strDir52.'/op.php'); @unlink($strDir52.'/include/global.php'); @rmdir($strDir52.'/include'); @rmdir($strDir52);
    foreach ((array) glob($strSessions52.'/*') as $strFichier) @unlink($strFichier);
    @rmdir($strSessions52);
}
register_shutdown_function('session52_nettoyer');

// Port libre
$rscSocket = @stream_socket_server('tcp://127.0.0.1:0');
if ($rscSocket) { $intPort52 = (int) substr(strrchr(stream_socket_get_name($rscSocket, false), ':'), 1); fclose($rscSocket); }

@mkdir($strDir52.'/include', 0777, true);
@mkdir($strSessions52, 0777, true);
file_put_contents($strDir52.'/include/global.php', '<?php define(\'_SES52_SESSION\', true);');
// Opérations « ses52_* » : celles du module prêt. « verrou52_* » : même fichier, sans le préfixe du module, donc sans libération.
file_put_contents($strDir52.'/op.php', '<?php
switch ($ploopi_op) {
    case "ses52_lent":      usleep(1500000); ploopi\session::set(array("ses52", "lent"), 1); ploopi\system::kill("fait");
    case "verrou52_lent":   usleep(1500000); ploopi\system::kill("fait");
    case "ses52_ecrire":    ploopi\session::set(array("ses52", "vite"), 1); ploopi\system::kill("fait");
    case "ses52_supprimer": ploopi\session::del(array("ses52", "vite")); ploopi\system::kill("fait");
    case "ses52_directe":   $_SESSION["ses52"]["directe"] = 1; ploopi\system::kill("fait");
    case "ses52_locale":    ploopi\session::local(array("ses52", "locale"), 1); ploopi\system::kill("fait");
    case "ses52_lire":      ploopi\system::kill(json_encode(array("liberee" => ploopi\session::released(), "ses52" => isset($_SESSION["ses52"]) ? $_SESSION["ses52"] : array())));
    case "verrou52_lire":   ploopi\system::kill(json_encode(array("liberee" => ploopi\session::released())));
}
');

db()->query("DELETE FROM ploopi_module_workspace WHERE id_module IN (SELECT id FROM ploopi_module WHERE label='ses52')");
db()->query("DELETE FROM ploopi_module WHERE label='ses52'");
db()->query("DELETE FROM ploopi_module_type WHERE label='ses52'");
db()->query("INSERT INTO ploopi_module_type (label, system, description, version, author, date)
             VALUES ('ses52', 0, 'module de verification', '1.0', 'tests', '".date('YmdHis')."')");
$intType52 = db()->insert_id;
db()->query("INSERT INTO ploopi_module (label, id_module_type, id_workspace, active, visible)
             VALUES ('ses52', {$intType52}, 2, 1, 1)");
$intModule52 = db()->insert_id;
db()->query("INSERT INTO ploopi_module_workspace (id_module, id_workspace, position, blockposition) VALUES ({$intModule52}, 2, 1, '')");

$strBase52Instance = cfg('base_url');
$strBase52 = "http://127.0.0.1:{$intPort52}";

$rscServeur52 = $intPort52 ? @proc_open(
    'exec '.escapeshellarg(PHP_BINARY).' -S 127.0.0.1:'.$intPort52.' -t '.escapeshellarg(PLOOPI_ROOT)
        .' -d session.save_path='.escapeshellarg($strSessions52).' -d request_order= -d variables_order=EGPCS -d short_open_tag=Off -d display_errors=Off '
        .escapeshellarg(PLOOPI_ROOT.'/tests/routeur.php'),
    array(0 => array('file', '/dev/null', 'r'), 1 => array('file', '/dev/null', 'w'), 2 => array('file', '/dev/null', 'w')),
    $arrTubes52, PLOOPI_ROOT, array_merge(getenv(), array('PHP_CLI_SERVER_WORKERS' => '4'))
) : false;

$booServeur52 = false;
if (is_resource($rscServeur52))
{
    for ($intEssai = 0; $intEssai < 50 && !$booServeur52; $intEssai++)
    {
        usleep(100000);
        $rscSocket = @fsockopen('127.0.0.1', $intPort52, $intErr, $strErr, 0.2);
        if ($rscSocket) { fclose($rscSocket); $booServeur52 = true; }
    }
}

/** Identifiant de session du bocal à cookies (cookie « ploopi<empreinte> », ou PHPSESSID) */
function session52_sid()
{
    preg_match('/\tploopi[0-9a-f]{64}\t([0-9a-zA-Z,-]+)/', (string) @file_get_contents(H::jar()), $arrMatches);
    return isset($arrMatches[1]) ? $arrMatches[1] : H::sid();
}

/**
 * Lance deux requêtes de la même session, la seconde 300 ms après la première
 *
 * @return array durée de la seconde requête (secondes), corps des deux réponses
 */
function session52_simultanees($strUrl1, $strUrl2)
{
    $rscMulti = curl_multi_init();
    $arrCurl = array();
    $arrDebut = array();
    $arrFin = array();

    foreach (array($strUrl1, $strUrl2) as $intRang => $strUrl)
    {
        $arrCurl[$intRang] = curl_init(cfg('base_url').$strUrl);
        curl_setopt_array($arrCurl[$intRang], array(CURLOPT_RETURNTRANSFER => 1, CURLOPT_COOKIEFILE => H::jar(), CURLOPT_TIMEOUT => 30));
    }

    curl_multi_add_handle($rscMulti, $arrCurl[0]);
    $arrDebut[0] = microtime(true);

    do
    {
        curl_multi_exec($rscMulti, $intActifs);

        if (!isset($arrDebut[1]) && microtime(true) - $arrDebut[0] >= 0.3)
        {
            curl_multi_add_handle($rscMulti, $arrCurl[1]);
            $arrDebut[1] = microtime(true);
            $intActifs = 1;
        }

        while ($arrInfo = curl_multi_info_read($rscMulti))
        {
            $intRang = array_search($arrInfo['handle'], $arrCurl, true);
            if ($intRang !== false) $arrFin[$intRang] = microtime(true);
        }

        if ($intActifs || !isset($arrDebut[1])) curl_multi_select($rscMulti, 0.02);
    }
    while ($intActifs || !isset($arrDebut[1]) || sizeof($arrFin) < 2);

    $arrCorps = array(curl_multi_getcontent($arrCurl[0]), curl_multi_getcontent($arrCurl[1]));
    foreach ($arrCurl as $rscCurl) { curl_multi_remove_handle($rscMulti, $rscCurl); curl_close($rscCurl); }
    curl_multi_close($rscMulti);

    return array($arrFin[1] - $arrDebut[1], $arrCorps);
}

if (!$booServeur52) T::skip('requêtes simultanées d\'une même session', 'serveur PHP à plusieurs processus non démarré');
else
{
    $GLOBALS['ploopi_tests_config']['base_url'] = $strBase52;

    H::reset();
    H::connexion();
    H::req('/admin.php?reloadsession=1');
    $arrEnv52 = explode('/', H::env());
    T::vrai('témoin : session connectée sur le second serveur', sizeof($arrEnv52) === 5, implode('/', $arrEnv52));
    $arrEnv52[0] = _PLOOPI_MENU_WORKSPACES; $arrEnv52[1] = 2; $arrEnv52[2] = $intModule52; $arrEnv52[3] = 'public';
    $strEnv52 = '&ploopi_env='.urlencode(implode('/', $arrEnv52));
    // La page fixe le contexte de la session : espace 2, module jetable
    H::req('/admin.php?'.substr($strEnv52, 1));

    $funcLire = function() use ($strEnv52) {
        $arrRep = H::req('/index-quick.php?ploopi_op=ses52_lire'.$strEnv52);
        $arrLu = json_decode($arrRep['body'], true);
        return is_array($arrLu) ? $arrLu : array('liberee' => null, 'ses52' => array());
    };

    $arrLu = $funcLire();
    T::vrai('opération du module prêt : session refermée avant son exécution', $arrLu['liberee'] === true);
    $arrRep = H::req('/index-quick.php?ploopi_op=verrou52_lire'.$strEnv52);
    T::contient('opération sans le préfixe du module : session gardée ouverte', '"liberee":false', $arrRep['body']);

    // Témoin : sans libération, la seconde requête attend la fin de la première
    list($fltDuree, $arrCorps) = session52_simultanees('/index-quick.php?ploopi_op=verrou52_lent'.$strEnv52, '/index-quick.php?ploopi_op=verrou52_lire'.$strEnv52);
    T::vrai('témoin : verrou tenu, la requête simultanée attend', $arrCorps[0] === 'fait' && $fltDuree > 0.8, sprintf('%.2f s', $fltDuree));

    // Module prêt : la seconde requête n'attend pas
    list($fltDuree, $arrCorps) = session52_simultanees('/index-quick.php?ploopi_op=ses52_lent'.$strEnv52, '/index-quick.php?ploopi_op=ses52_ecrire'.$strEnv52);
    T::vrai('module prêt : la requête simultanée n\'attend pas', $arrCorps[0] === 'fait' && $arrCorps[1] === 'fait' && $fltDuree < 0.8, sprintf('%.2f s', $fltDuree));

    // La première a écrit après la seconde : les deux écritures sont dans la session
    $arrLu = $funcLire();
    T::vrai('écriture reportée en fin de requête (session::set() après libération)', !empty($arrLu['ses52']['lent']));
    T::vrai('sans écraser celle de la requête simultanée', !empty($arrLu['ses52']['vite']), json_encode($arrLu['ses52']));

    H::req('/index-quick.php?ploopi_op=ses52_supprimer'.$strEnv52);
    $arrLu = $funcLire();
    T::vrai('suppression reportée (session::del())', !isset($arrLu['ses52']['vite']) && !empty($arrLu['ses52']['lent']), json_encode($arrLu['ses52']));

    H::req('/index-quick.php?ploopi_op=ses52_directe'.$strEnv52);
    $arrLu = $funcLire();
    T::vrai('écriture directe après libération : reportée quand même', !empty($arrLu['ses52']['directe']), json_encode($arrLu['ses52']));

    H::req('/index-quick.php?ploopi_op=ses52_locale'.$strEnv52);
    $arrLu = $funcLire();
    T::vrai('valeur de travail (session::local()) : non enregistrée', !isset($arrLu['ses52']['locale']), json_encode($arrLu['ses52']));

    // Sans rien à écrire, la session n'est pas rouverte : son fichier ne bouge pas
    $strFichier52 = is_file($strSessions52.'/sess_'.session52_sid()) ? $strSessions52.'/sess_'.session52_sid() : chemin_session(session52_sid());
    if ($strFichier52 === false) T::skip('session non rouverte sans écriture', 'fichier de session introuvable');
    else
    {
        $strAvant52 = (string) file_get_contents($strFichier52);
        clearstatcache();
        $intAvant52 = filemtime($strFichier52);
        sleep(1);
        H::req('/index-quick.php?ploopi_op=ses52_lire'.$strEnv52);
        H::req('/index-quick.php?ploopi_op=ses52_locale'.$strEnv52);
        clearstatcache();
        T::vrai('rien à écrire : session identique', $strAvant52 === (string) file_get_contents($strFichier52));
    }

    // Le contexte de la page n'est pas emporté par le report d'une écriture
    $arrEnvSys = $arrEnv52; $arrEnvSys[2] = _PLOOPI_MODULE_SYSTEM; $arrEnvSys[3] = 'admin';
    H::req('/admin.php?ploopi_env='.urlencode(implode('/', $arrEnvSys)));
    H::req('/index-quick.php?ploopi_op=ses52_ecrire'.$strEnv52);
    T::eq('le report d\'une écriture ne change pas le contexte de la session', implode('/', $arrEnvSys), H::env());
    $arrLu = $funcLire();
    T::vrai('et l\'écriture est bien enregistrée', !empty($arrLu['ses52']['vite']), json_encode($arrLu['ses52']));

    // Session fermée entre-temps (déconnexion dans un autre onglet) : rien n'y est écrit
    $strJar52 = (string) file_get_contents(H::jar());
    list($fltDuree, $arrCorps) = session52_simultanees('/index-quick.php?ploopi_op=ses52_lent'.$strEnv52, '/admin.php?ploopi_logout'.$strEnv52);
    file_put_contents(H::jar(), $strJar52);
    $arrRep = H::req('/admin.php');
    T::chk('déconnexion pendant la requête : la session reste fermée', stripos($arrRep['headers'], 'Ploopi-Connected: 1') === false);

    $GLOBALS['ploopi_tests_config']['base_url'] = $strBase52Instance;
}

session52_nettoyer();
T::chk('module jetable retiré', !is_dir($strDir52));

exit(T::bilan());
