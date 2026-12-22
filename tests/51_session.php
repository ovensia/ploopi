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
 * Suite 51 — sessions : requêtes servies sans session, variables hors session, purge
 * du dossier des sessions, libération anticipée du verrou.
 *
 * - robots.txt, le rapport CSP, backend.php et webservice.php (client sans cookie) ne
 *   créent plus de session : ni cookie, ni fichier de session ;
 * - le jeton anti-CSRF est tiré une fois par session, et non plus à chaque page ;
 * - le fichier CSV d'un import d'utilisateurs n'est plus gardé en session ;
 * - session::gc_files() supprime les verrous orphelins du gestionnaire « file » et les
 *   dossiers de variables sérialisées abandonnés ;
 * - gestionnaire « file » : une session détruite n'abandonne plus son fichier de verrou ;
 * - gestionnaire « db » : une requête qui n'obtient pas le verrou n'écrit pas la session.
 *
 * @package ploopi
 * @subpackage tests
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

require __DIR__.'/bootstrap.php';

exiger_instance();
amorcer_socle();

/** Nombre de fichiers de session natifs (gestionnaire « php »), ou null si le dossier est inconnu */
function session51_compter()
{
    $strDossier = cfg('session_path');
    if (empty($strDossier) || !is_dir($strDossier)) return null;
    return count(glob(rtrim($strDossier, '/').'/sess_*'));
}

/** Bascule le gestionnaire de session de l'instance (config/config.php), null pour restaurer */
function session51_gestionnaire($strGestionnaire)
{
    static $strOrigine = null;
    $strConfig = PLOOPI_ROOT.'/config/config.php';

    if (is_null($strOrigine))
    {
        $strOrigine = (string) file_get_contents($strConfig);
        // restauration quoi qu'il arrive, même sur une erreur de la suite
        register_shutdown_function(function () use ($strConfig, &$strOrigine) { file_put_contents($strConfig, $strOrigine); });
    }

    $strContenu = is_null($strGestionnaire) ? $strOrigine : preg_replace("/define *\\( *'_PLOOPI_SESSION_HANDLER' *, *'[a-z]+' *\\)/", "define ('_PLOOPI_SESSION_LOCKTIME', 2); define ('_PLOOPI_SESSION_HANDLER', '{$strGestionnaire}')", $strOrigine, -1, $intRemplacements);
    file_put_contents($strConfig, $strContenu);
    // l'opcache du serveur revalide les fichiers toutes les 2 s (revalidate_freq)
    sleep(3);
    H::reset();

    return is_null($strGestionnaire) || $intRemplacements > 0;
}

/** Identifiant de session du gestionnaire interne (cookie « ploopi<sha256> ») */
function session51_sid()
{
    preg_match('/\tploopi[0-9a-f]{64}\t([0-9a-zA-Z,-]+)/', (string) @file_get_contents(H::jar()), $arrMatches);
    return isset($arrMatches[1]) ? $arrMatches[1] : '';
}

/** Environnement de la page courante, réglé sur l'administration (espace 2, module system) */
function session51_env()
{
    $arrEnv = explode('/', H::env());
    if (sizeof($arrEnv) !== 5) return '';
    $arrEnv[0] = _PLOOPI_MENU_WORKSPACES;
    $arrEnv[1] = 2;
    $arrEnv[2] = _PLOOPI_MODULE_SYSTEM;
    $arrEnv[3] = 'admin';
    return implode('/', $arrEnv);
}

/** Suit une redirection interne */
function session51_suivre($arrRep)
{
    if ($arrRep['code'] === 302 && preg_match('/Location: (\S+)/i', $arrRep['headers'], $arrM) && parse_url($arrM[1], PHP_URL_HOST) === parse_url(cfg('base_url'), PHP_URL_HOST))
    {
        $arrLoc = parse_url($arrM[1]);
        return H::req($arrLoc['path'].(empty($arrLoc['query']) ? '' : '?'.$arrLoc['query']));
    }
    return $arrRep;
}

T::section('Requêtes servies sans session');

$arrSansSession = array(
    'robots.txt'                    => array('/robots.txt', null),
    'rapport CSP'                   => array('/index-quick.php?ploopi_op=ploopi_csp_report', '{"csp-report":{"document-uri":"http://exemple.test/","violated-directive":"script-src"}}'),
    'backend.php sans cookie'       => array('/backend.php?ploopi_moduleid=1', null),
    'webservice.php sans cookie'    => array('/webservice.php?module=system', null),
);

foreach ($arrSansSession as $strLibelle => $arrRequete)
{
    H::reset();
    $intAvant = session51_compter();
    $arrRep = H::req($arrRequete[0], $arrRequete[1]);
    T::vrai("{$strLibelle} : aucun cookie de session", $arrRep['code'] !== 0 && stripos($arrRep['headers'], 'Set-Cookie:') === false, "HTTP {$arrRep['code']}");
    if (is_null($intAvant)) T::skip("{$strLibelle} : aucun fichier de session", 'dossier de sessions introuvable, voir session_path');
    else T::eq("{$strLibelle} : aucun fichier de session", $intAvant, session51_compter());
}

H::reset();
$arrRep = H::req('/robots.txt');
T::vrai('robots.txt est toujours servi', $arrRep['code'] === 200 && stripos($arrRep['body'], 'User-agent') !== false, "HTTP {$arrRep['code']}");

// Témoins : les pages gardent leur session, et un client qui présente un cookie garde la sienne
H::reset();
$arrRep = H::req('/admin.php');
T::vrai('témoin : la page de connexion ouvre une session', stripos($arrRep['headers'], 'Set-Cookie:') !== false);
$strSid = H::sid();
$arrRep = H::req('/backend.php?ploopi_moduleid=1');
T::vrai('backend.php avec cookie : la session du client est conservée', $strSid !== '' && $strSid === H::sid() && chemin_session($strSid) !== false);

H::reset();
$arrRep = H::req('/webservice.php?module=system&ploopi_login='.urlencode(cfg('admin_login')).'&ploopi_password='.urlencode(cfg('admin_password')));
T::vrai('webservice.php identifié dans la requête : session ouverte comme auparavant', stripos($arrRep['headers'], 'Set-Cookie:') !== false, "HTTP {$arrRep['code']}");

T::section('Jeton anti-CSRF : un par session');

H::reset();
H::connexion();
H::req('/admin.php');
$strEnvA = H::env();
$strJetonA = (string) (explode('/', $strEnvA)[4] ?? '');
T::vrai('la session connectée porte un jeton', preg_match('/^[0-9a-f]{32}$/', $strJetonA) === 1, $strEnvA);

H::req('/admin.php');
H::req('/admin.php');
T::eq('le jeton est le même d\'une page à l\'autre', $strJetonA, (string) (explode('/', H::env())[4] ?? ''));

$strFichierSession = chemin_session(H::sid());
if ($strFichierSession === false) T::skip('une page ne réécrit pas le jeton en session', 'dossier de sessions introuvable, voir session_path');
else
{
    T::eq('la session ne garde qu\'un jeton', 1, preg_match_all('/s:32:"[0-9a-f]{32}";i:\d+;/', (string) file_get_contents($strFichierSession)));
    T::contient('ce jeton est celui des pages', '"'.$strJetonA.'"', (string) file_get_contents($strFichierSession));
}

$arrRep = H::req('/admin.php?system_level=work&ploopi_env='.urlencode($strEnvA));
T::contientpas('le jeton de la première page est toujours accepté', 'Jeton non valide', $arrRep['body']);

$arrEnvFaux = explode('/', $strEnvA);
$arrEnvFaux[4] = str_repeat('0', 32);
$arrRep = H::req('/admin.php?system_level=work&ploopi_env='.urlencode(implode('/', $arrEnvFaux)));
T::contient('un jeton inventé est refusé', 'Jeton non valide', $arrRep['body']);

// Nouvelle connexion : nouveau jeton, celui de la session précédente ne vaut plus rien
H::reset();
H::connexion();
H::req('/admin.php');
$strJetonB = (string) (explode('/', H::env())[4] ?? '');
T::vrai('une nouvelle connexion tire un nouveau jeton', $strJetonB !== '' && $strJetonB !== $strJetonA);
$arrRep = H::req('/admin.php?system_level=work&ploopi_env='.urlencode($strEnvA));
T::contient('le jeton de la session précédente est refusé', 'Jeton non valide', $arrRep['body']);

T::section('Session inchangée d\'une requête à l\'autre');

/**
 * La date de la dernière requête, le jeton, l'URI et le nom du script étaient réécrits à
 * chaque requête : la session changeait à chaque seconde. Deux requêtes d'une même minute
 * la laissent désormais identique, ce qui permettra de la refermer dès sa lecture.
 */
H::reset();
H::connexion();
H::req('/admin.php');
H::req('/admin.php');
$strFichierSession = chemin_session(H::sid());

if ($strFichierSession === false) T::skip('session identique après une page, une opération et un appel light', 'dossier de sessions introuvable, voir session_path');
else
{
    $strEnvStable = H::env();
    $strAvant = (string) file_get_contents($strFichierSession);
    sleep(2);
    H::req('/admin.php?ploopi_env='.urlencode($strEnvStable));
    T::vrai('une page, deux secondes plus tard : session identique', $strAvant === (string) file_get_contents($strFichierSession));
    sleep(1);
    H::req('/index-quick.php?ploopi_op=tickets_getnum&ploopi_env='.urlencode($strEnvStable));
    H::req('/admin-light.php?ploopi_op=ploopi_inexistante&ploopi_env='.urlencode($strEnvStable));
    T::vrai('une opération et un appel light : session identique', $strAvant === (string) file_get_contents($strFichierSession));
    T::contientpas('ni l\'URI ni le nom du script ne sont gardés en session', '"scriptname"', $strAvant);
}

T::eq('pas d\'écriture de la date de dernière requête : une minute au plus', min(60, intdiv((int) _PLOOPI_SESSIONTIME, 20)), ploopi\session::lastrequeststep());

/**
 * Avance ou recule la date de la dernière requête dans le fichier de session (format du
 * gestionnaire php) et renvoie sa valeur après coup. session_decode() exige une session
 * active, impossible à ouvrir après la première sortie de la suite : un sous-processus s'en
 * charge, dans un dossier de sessions temporaire.
 *
 * @param string $strFichier fichier de session du serveur
 * @param int|null $intRecul secondes à retrancher, null pour lire seulement
 * @return int date de la dernière requête
 */
function session51_derniere($strFichier, $intRecul = null)
{
    $strCode = <<<'PHP'
session_save_path(sys_get_temp_dir());
session_start();
session_decode((string) file_get_contents($argv[1]));
if ($argv[2] !== '')
{
    $_SESSION['ploopi']['lastrequesttime'] -= (int) $argv[2];
    file_put_contents($argv[1], session_encode());
}
echo (int) $_SESSION['ploopi']['lastrequesttime'];
session_destroy();
PHP;
    return (int) shell_exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($strCode).' '.escapeshellarg($strFichier).' '.escapeshellarg(is_null($intRecul) ? '' : (string) $intRecul).' 2>/dev/null');
}

if ($strFichierSession === false) T::skip('date de dernière requête et expiration par inactivité', 'dossier de sessions introuvable, voir session_path');
else
{
    // Au-delà du pas, la date est réécrite
    $intPas = ploopi\session::lastrequeststep();
    $intVieillie = session51_derniere($strFichierSession, $intPas + 5);
    $arrRep = H::req('/admin.php');
    $intRelue = session51_derniere($strFichierSession);
    T::chk('au-delà du pas : la session reste ouverte', stripos($arrRep['headers'], 'Ploopi-Connected: 1') !== false);
    T::vrai('au-delà du pas : la date de dernière requête est réécrite', $intRelue >= $intVieillie + $intPas + 5, "{$intVieillie} puis {$intRelue}");

    // Inactivité juste sous la durée de session : encore ouverte
    session51_derniere($strFichierSession, (int) _PLOOPI_SESSIONTIME - 30);
    $arrRep = H::req('/admin.php');
    T::chk('inactivité sous _PLOOPI_SESSIONTIME : la session reste ouverte', stripos($arrRep['headers'], 'Ploopi-Connected: 1') !== false);

    // Au-delà : fermée
    session51_derniere($strFichierSession, (int) _PLOOPI_SESSIONTIME + 30);
    $arrRep = session51_suivre(H::req('/admin.php'));
    $arrRep = H::req('/admin.php');
    T::chk('inactivité au-delà de _PLOOPI_SESSIONTIME : la session est fermée', stripos($arrRep['headers'], 'Ploopi-Connected: 0') !== false);
}

T::section('Contexte de requête hors session (ploopi\context)');

/**
 * Un appel light ou une opération rapide travaille dans le contexte de son URL (ploopi_env)
 * sans changer celui de la session : seule une page (admin.php, index.php) le fixe. Module
 * jetable dont l'opération note le contexte dans lequel elle s'exécute.
 */
$strDirCtx = PLOOPI_ROOT.'/modules/ctx51';
$strTemoinCtx = sys_get_temp_dir().'/ctx51_temoin';
@mkdir($strDirCtx, 0777, true);
file_put_contents($strDirCtx.'/op.php', '<?php
if ($ploopi_op == "ctx51_contexte") file_put_contents("'.$strTemoinCtx.'", ploopi\context::moduleid()."|".ploopi\context::moduletype()."|".ploopi\context::action()."|".$_SESSION["ploopi"]["env"]);
');
db()->query("DELETE FROM ploopi_module_workspace WHERE id_module IN (SELECT id FROM ploopi_module WHERE label='ctx51')");
db()->query("DELETE FROM ploopi_module WHERE label='ctx51'");
db()->query("DELETE FROM ploopi_module_type WHERE label='ctx51'");
db()->query("INSERT INTO ploopi_module_type (label, system, description, version, author, date)
             VALUES ('ctx51', 0, 'module de verification', '1.0', 'tests', '".date('YmdHis')."')");
$intTypeCtx = db()->insert_id;
db()->query("INSERT INTO ploopi_module (label, id_module_type, id_workspace, active, visible)
             VALUES ('ctx51', {$intTypeCtx}, 2, 1, 1)");
$intModuleCtx = db()->insert_id;
db()->query("INSERT INTO ploopi_module_workspace (id_module, id_workspace, position, blockposition) VALUES ({$intModuleCtx}, 2, 1, '')");
// Instance du même type, rattachée à aucun espace
db()->query("INSERT INTO ploopi_module (label, id_module_type, id_workspace, active, visible)
             VALUES ('ctx51', {$intTypeCtx}, 2, 1, 1)");
$intModuleHors = db()->insert_id;

H::reset();
H::connexion();
H::req('/admin.php?reloadsession=1');
$strEnvSystem = session51_env();
H::req('/admin.php?ploopi_env='.urlencode($strEnvSystem));
$arrEnvCtx = explode('/', $strEnvSystem);
$arrEnvCtx[2] = $intModuleCtx; $arrEnvCtx[3] = 'public';
$strEnvCtx = implode('/', $arrEnvCtx);
$arrEnvCtx[2] = $intModuleHors;
$strEnvHors = implode('/', $arrEnvCtx);
$strFichierCtx = chemin_session(H::sid());

$funcContexte = function($strUrl) use ($strTemoinCtx) {
    @unlink($strTemoinCtx);
    H::req($strUrl);
    return file_exists($strTemoinCtx) ? explode('|', (string) file_get_contents($strTemoinCtx)) : array('', '', '', '');
};

// Opération rapide : contexte de l'URL, et non celui laissé par la dernière requête
$arrCtx = $funcContexte('/index-quick.php?ploopi_op=ctx51_contexte&ploopi_env='.urlencode($strEnvSystem));
T::eq('opération rapide, env de system : exécutée dans system', _PLOOPI_MODULE_SYSTEM.'|system|admin', implode('|', array_slice($arrCtx, 0, 3)));

if ($strFichierCtx === false) $strAvantCtx = null;
else $strAvantCtx = (string) file_get_contents($strFichierCtx);

$arrCtx = $funcContexte('/index-quick.php?ploopi_op=ctx51_contexte&ploopi_env='.urlencode($strEnvCtx));
T::eq('opération rapide, env d\'un autre module : exécutée dans ce module', $intModuleCtx.'|ctx51|public', implode('|', array_slice($arrCtx, 0, 3)));
T::eq('opération rapide : l\'environnement suit', $strEnvCtx, $arrCtx[3]);

$arrCtx = $funcContexte('/admin-light.php?ploopi_op=ctx51_contexte&ploopi_env='.urlencode($strEnvCtx));
T::eq('appel light, env d\'un autre module : exécuté dans ce module', $intModuleCtx.'|ctx51|public', implode('|', array_slice($arrCtx, 0, 3)));

if (is_null($strAvantCtx)) T::skip('session identique après une opération et un appel light d\'un autre module', 'dossier de sessions introuvable, voir session_path');
else T::vrai('opération et appel light d\'un autre module : session identique', $strAvantCtx === (string) file_get_contents($strFichierCtx));

// Le contexte de la page n'a pas bougé : une requête sans ploopi_env le retrouve
H::req('/admin.php');
T::eq('la page suivante retrouve le contexte de la page précédente', $strEnvSystem, H::env());

// Instance hors de l'espace : l'opération rapide reste dans le contexte de la session
$arrCtx = $funcContexte('/index-quick.php?ploopi_op=ctx51_contexte&ploopi_env='.urlencode($strEnvHors));
T::eq('opération rapide, instance hors de l\'espace : contexte de la session', _PLOOPI_MODULE_SYSTEM.'|system', implode('|', array_slice($arrCtx, 0, 2)));

// Une page fixe toujours le contexte de la session
H::req('/admin.php?ploopi_env='.urlencode($strEnvCtx));
H::req('/admin.php');
T::eq('une page fixe le contexte de la session', $strEnvCtx, H::env());
$arrCtx = $funcContexte('/index-quick.php?ploopi_op=ctx51_contexte&ploopi_env='.urlencode($strEnvSystem));
T::eq('et l\'opération d\'un autre onglet garde le sien', _PLOOPI_MODULE_SYSTEM.'|system|admin', implode('|', array_slice($arrCtx, 0, 3)));
H::req('/admin.php');
T::eq('sans changer celui de la page', $strEnvCtx, H::env());

// Un changement d'espace par un appel light reste acquis (paramètres rechargés en session)
$arrRep = H::req('/admin-light.php?ploopi_op=ploopi_inexistante&ploopi_mainmenu='._PLOOPI_MENU_MYWORKSPACE.'&ploopi_env='.urlencode($strEnvCtx));
H::req('/admin.php');
T::eq('un changement de menu par un appel light reste acquis', (string) _PLOOPI_MENU_MYWORKSPACE, (string) (explode('/', H::env())[0] ?? ''));

// Nettoyage
db()->query("DELETE FROM ploopi_module_workspace WHERE id_module = {$intModuleCtx}");
db()->query("DELETE FROM ploopi_module WHERE id IN ({$intModuleCtx}, {$intModuleHors})");
db()->query("DELETE FROM ploopi_module_type WHERE id = {$intTypeCtx}");
@unlink($strDirCtx.'/op.php'); @rmdir($strDirCtx); @unlink($strTemoinCtx);
T::chk('module jetable retiré', !is_dir($strDirCtx));

T::section('Import CSV d\'utilisateurs hors session');

H::reset();
H::connexion();
H::req('/admin.php');

// L'import se fait dans un groupe d'utilisateurs
$intGroupe = (int) db()->query('SELECT MIN(id) g FROM ploopi_group WHERE system = 0')->fetch_assoc()['g'];
$arrRep = session51_suivre(H::req("/admin.php?system_level=org&groupid={$intGroupe}&usrTabItem=tabUserImport&ploopi_env=".urlencode(session51_env())));
T::contient('témoin : formulaire d\'import servi', 'system_user_file', $arrRep['body']);

$strCsv = tempnam(sys_get_temp_dir(), 'ploopi_csv');
file_put_contents($strCsv, "login;password;lastname;firstname;email\nsession51_marqueur;Azerty!12345;Session;Cinquante;session51@example.test\n");

$arrRep = H::req('/admin.php?ploopi_op=system_user_import&ploopi_env='.urlencode(session51_env()), array('system_user_sep' => ';', 'system_user_file' => new CURLFile($strCsv, 'text/csv', 'utilisateurs.csv')));
$arrRep = session51_suivre($arrRep);
@unlink($strCsv);

T::contient('l\'aperçu affiche les lignes du fichier', 'session51_marqueur', $arrRep['body']);

$strFichierSession = chemin_session(H::sid());
if ($strFichierSession === false) T::skip('le fichier CSV n\'est pas en session', 'dossier de sessions introuvable, voir session_path');
else T::contientpas('le fichier CSV n\'est pas en session', 'session51_marqueur', (string) file_get_contents($strFichierSession));

$strDossierSv = _PLOOPI_PATHDATA.'/session/'.H::sid().'/sv';
T::vrai('il est rangé dans une variable sérialisée de la session', is_dir($strDossierSv) && count(glob($strDossierSv.'/*')) > 0, $strDossierSv);

// L'import traité, le fichier (mots de passe compris) n'est pas conservé
$intSvAvant = count(glob($strDossierSv.'/*'));
session51_suivre(H::req("/admin.php?system_level=org&groupid={$intGroupe}&usrTabItem=tabUserImport&op=import&ploopi_env=".urlencode(session51_env())));
$objRs = db()->query("SELECT COUNT(*) c FROM ploopi_user WHERE login = 'session51_marqueur'");
T::eq('l\'utilisateur du fichier est importé', 1, (int) $objRs->fetch_assoc()['c']);
T::eq('la variable sérialisée est supprimée après l\'import', $intSvAvant - 1, count(glob($strDossierSv.'/*')));

db()->query("DELETE FROM ploopi_group_user WHERE id_user IN (SELECT id FROM ploopi_user WHERE login = 'session51_marqueur')");
db()->query("DELETE FROM ploopi_user WHERE login = 'session51_marqueur'");

T::section('Purge du dossier des sessions (session::gc_files)');

$strBase = _PLOOPI_PATHDATA.'/session';
if (!is_dir($strBase)) mkdir($strBase, 0700, true);

$intVieux = time() - 30 * 86400;
$arrPurge = array(
    'verrou orphelin ancien'                    => array("{$strBase}/session51a.lock", true),
    'verrou orphelin récent'                    => array("{$strBase}/session51b.lock", false),
    'session « file » périmée'                  => array("{$strBase}/session51c", true),
    'verrou de la session « file » périmée'     => array("{$strBase}/session51c.lock", true),
    'session « file » vivante'                  => array("{$strBase}/session51d", false),
    'verrou de la session « file » vivante'     => array("{$strBase}/session51d.lock", false),
    'variables sérialisées abandonnées'         => array("{$strBase}/session51e", true),
    'variables sérialisées récentes'            => array("{$strBase}/session51f", false),
);

touch("{$strBase}/session51a.lock", $intVieux);
touch("{$strBase}/session51b.lock");
foreach (array('c' => $intVieux, 'd' => time()) as $strLettre => $intDate)
{
    @mkdir("{$strBase}/session51{$strLettre}");
    file_put_contents("{$strBase}/session51{$strLettre}/data", 'x');
    touch("{$strBase}/session51{$strLettre}/data", $intDate);
    touch("{$strBase}/session51{$strLettre}.lock", $intVieux);
}
foreach (array('e' => $intVieux, 'f' => time()) as $strLettre => $intDate)
{
    @mkdir("{$strBase}/session51{$strLettre}/sv", 0700, true);
    file_put_contents("{$strBase}/session51{$strLettre}/sv/variable", 'x');
    touch("{$strBase}/session51{$strLettre}/sv", $intDate);
    touch("{$strBase}/session51{$strLettre}", $intDate);
}

ploopi\session::gc_files(3600);
clearstatcache();

foreach ($arrPurge as $strLibelle => $arrCas) T::eq($strLibelle.($arrCas[1] ? ' : supprimé' : ' : conservé'), !$arrCas[1], file_exists($arrCas[0]));

foreach (glob("{$strBase}/session51*") as $strReste) is_dir($strReste) ? ploopi\fs::deletedir($strReste) : unlink($strReste);

T::vrai('session::release() ne fait rien sans session ouverte (CLI)', ploopi\session::release() === false && ploopi\session::released() === false);

T::section('Gestionnaire « file » : verrou supprimé avec la session');

if (!session51_gestionnaire('file')) T::skip('gestionnaire « file »', '_PLOOPI_SESSION_HANDLER introuvable dans config/config.php');
else
{
    H::req('/admin.php');
    $strSidAnonyme = session51_sid();
    T::vrai('la session est rangée dans le dossier des sessions', $strSidAnonyme !== '' && is_file("{$strBase}/{$strSidAnonyme}/data"), 'sid='.$strSidAnonyme);

    // La connexion régénère l'identifiant : l'ancienne session est détruite
    H::connexion();
    $arrRep = H::req('/admin.php');
    clearstatcache();
    $strSidConnecte = session51_sid();
    T::chk('connexion établie', stripos($arrRep['headers'], 'Ploopi-Connected: 1') !== false);
    T::vrai('l\'identifiant de session a changé', $strSidConnecte !== '' && $strSidConnecte !== $strSidAnonyme);
    T::vrai('l\'ancienne session est supprimée, verrou compris', !file_exists("{$strBase}/{$strSidAnonyme}") && !file_exists("{$strBase}/{$strSidAnonyme}.lock"));
    T::vrai('la session courante garde son verrou', is_file("{$strBase}/{$strSidConnecte}.lock"));
}

T::section('Gestionnaire « db » : verrou non obtenu, session non écrite');

if (!session51_gestionnaire('db')) T::skip('gestionnaire « db »', '_PLOOPI_SESSION_HANDLER introuvable dans config/config.php');
else
{
    H::connexion();
    H::req('/admin.php');
    $strSid = session51_sid();
    $strSidSql = db()->real_escape_string($strSid);
    $funcAcces = function () use ($strSidSql) {
        $arrLigne = db()->query("SELECT `access` a FROM ploopi_session WHERE id = '{$strSidSql}'")->fetch_assoc();
        return empty($arrLigne) ? 0 : (int) $arrLigne['a'];
    };
    $intAvant = $funcAcces();
    T::vrai('la session est stockée en base', $intAvant > 0, 'sid='.$strSid);

    // Témoin : une requête ordinaire enregistre la session (date d'accès, à la seconde)
    sleep(1);
    H::req('/admin.php');
    $intTemoin = $funcAcces();
    T::vrai('témoin : une requête enregistre la session', $intTemoin > $intAvant, "{$intAvant} puis {$intTemoin}");

    // La suite tient le verrou : la requête attend _PLOOPI_SESSION_LOCKTIME (2 s ici), puis
    // sert la page sans écrire la session, que la requête qui tient le verrou va écrire
    $arrVerrou = db()->query("SELECT GET_LOCK('ploopi_lock_{$strSidSql}', 5) v")->fetch_assoc();
    T::eq('la suite prend le verrou de la session', 1, (int) $arrVerrou['v']);

    $fltDebut = microtime(true);
    $arrRep = H::req('/admin.php');
    $fltDuree = microtime(true) - $fltDebut;
    T::vrai('une requête de la même session attend le verrou', $fltDuree >= 1.5, sprintf('%.1f s', $fltDuree));
    T::vrai('passé le délai, la page est servie', $arrRep['code'] === 200 && stripos($arrRep['headers'], 'Ploopi-Connected: 1') !== false, "HTTP {$arrRep['code']}");
    T::eq('la session n\'a pas été écrite sans le verrou', $intTemoin, $funcAcces());

    db()->query("SELECT RELEASE_LOCK('ploopi_lock_{$strSidSql}')");

    $arrRep = H::req('/admin.php');
    T::chk('le verrou rendu, la session est de nouveau servie', stripos($arrRep['headers'], 'Ploopi-Connected: 1') !== false);
}

session51_gestionnaire(null);

exit(T::bilan('51_session'));
