#!/usr/bin/env node
/**
 * Recette de l'authentification déléguée à un SSO (OpenID Connect), de bout en bout,
 * contre le Keycloak de développement (Playwright, Chromium).
 *
 *   tests/instance.sh sso                  sur l'instance montée (mode OIDC le temps de la recette)
 *   tests/instance.sh test --sso           suite complète, puis cette recette
 *
 * Prérequis : Keycloak démarré avec le realm de doc/sso/keycloak-realm-ploopi.json
 * (tools/keycloak_dev.sh, dans un autre terminal). Utilisateurs de ce realm :
 * jdupont (identifiant SSO 100001, rattachement extranet), pmartin (999999, intranet),
 * cdurand (sans identifiant SSO). Mot de passe : Ploopi2026!
 *
 * tests/instance.sh bascule l'instance en mode 'oidc' et rattache le compte admin à
 * jdupont avant d'appeler ce script, puis remet le mode 'local'. Le script crée le
 * compte pmartin par l'écran d'administration et modifie deux paramètres du module
 * system, qu'il remet à leur valeur : à lancer après la suite, sur une instance
 * jetable.
 *
 * Scénarios : connexion nominale, profil, « Retour SSO » (fenêtre d'avertissement,
 * pas de reconnexion silencieuse, « Se reconnecter »), refus (identifiant inconnu,
 * revendication absente, compte sans espace de travail, réponse falsifiée), double
 * authentification exigée (niveau insuffisant refusé, niveau suffisant accepté),
 * réglages ProConnect (identifiant dans l'objet custom, rattachement traduit de idp_id), chemins
 * de mot de passe fermés, fiche et création d'un compte sous ploopi4, retour vers
 * l'URL du rattachement, déconnexion complète. Chaque refus doit être journalisé.
 *
 * Résultat dans PLOOPI_SSO_DOSSIER (tests/resultats/<version de PHP>/sso/) : une
 * capture par étape et resultats.json, que tests/rapport.php reprend dans junit.xml
 * et rapport.html. Code retour 1 si un contrôle échoue, 2 si la recette ne peut pas
 * être menée.
 *
 * Variables (renseignées par tests/instance.sh) : PLOOPI_SSO_URL (URL de l'instance,
 * sur « localhost » comme dans le realm), PLOOPI_SSO_KEYCLOAK, PLOOPI_SSO_DOSSIER,
 * PLOOPI_SSO_MYSQL (commande mysql vers la base de l'instance, sans requête).
 *
 * @package ploopi
 * @subpackage tests
 * @copyright Ovensia
 * @license GNU General Public License (GPL)
 * @author Ovensia
 */

'use strict';

const fs = require('fs');
const path = require('path');
const { execSync } = require('child_process');
let chromium;
try {
    ({ chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright'));
} catch (e) {
    console.error('Module Node « playwright » introuvable : npm install -g playwright && npx playwright install chromium');
    process.exit(2);
}

const BASE = process.env.PLOOPI_SSO_URL || 'http://localhost:8099';
const KC = process.env.PLOOPI_SSO_KEYCLOAK || 'http://localhost:8080';
const DOSSIER = process.env.PLOOPI_SSO_DOSSIER || path.join(__dirname, 'captures');
const MYSQL = process.env.PLOOPI_SSO_MYSQL || '';
const MDP_KC = 'Ploopi2026!';

const controles = [];
let scenario = '';
const etape = (nom) => { scenario = nom; console.log(`\n${nom}`); };
const ok = (libelle, condition, detail = '') => {
    controles.push({ scenario, libelle, ok: !!condition, detail: String(detail) });
    console.log(`  [${condition ? ' ok ' : 'ÉCHEC'}] ${libelle}${detail ? ' — ' + detail : ''}`);
};
// Valeurs écrites par ce script seulement : aucune donnée extérieure dans les requêtes
const sql = (requete) => execSync(`${MYSQL} -N -e "${requete}"`, { encoding: 'utf8' }).trim();
const param = (nom, valeur) => sql(`UPDATE ploopi_param_default SET value='${valeur}' WHERE id_module=1 AND name='${nom}'`);
// Refus journalisés portant un motif (horodatage à la seconde : on compte, on ne trie pas)
const refus = (motif) => Number(sql(`SELECT COUNT(*) FROM ploopi_user_action_log WHERE id_action = 26 AND id_record LIKE 'SSO : %${motif}%'`));

async function capture(page, nom) { await page.screenshot({ path: path.join(DOSSIER, `${nom}.png`) }); }

async function contexte(navigateur) {
    const ctx = await navigateur.newContext({ viewport: { width: 1280, height: 800 } });
    return { ctx, p: await ctx.newPage() };
}

// Ouvre l'application ; si le portail présente son formulaire, s'y identifie
async function connexion(navigateur, utilisateur, fournisseur = '') {
    const { ctx, p } = await contexte(navigateur);
    await p.goto(`${BASE}/admin.php${fournisseur ? '?ploopi_sso_provider=' + fournisseur : ''}`);
    if (p.url().startsWith(KC)) {
        await p.fill('#username', utilisateur);
        await p.fill('#password', MDP_KC);
        await naviguer(p, () => p.click('#kc-login'));
    }
    return { ctx, p };
}

const connecte = async (p) => (await p.locator('.p4-user-btn').count()) === 1;

// Clic qui charge une nouvelle page. waitForLoadState('networkidle') seul répond aussitôt
// si la page courante est déjà au repos, avant même la navigation : le contrôle suivant
// lisait alors l'ancienne page (constaté sous tests/docker.sh --sso).
async function naviguer(p, clic) {
    await Promise.all([p.waitForEvent('framenavigated', (f) => f === p.mainFrame()), clic()]);
    await p.waitForLoadState('networkidle');
}

async function retourSso(p) {
    await p.click('.p4-user-btn');
    await p.click('[data-p4-open="p4-sso-logout"]');
    await p.waitForSelector('#p4-sso-logout.p4-open');
    await naviguer(p, () => p.click('#p4-sso-logout a.p4-btn-primary'));
}

async function ouvrirCreation(p) {
    if (!(await p.locator('a', { hasText: 'Groupe Principal' }).count())) {
        await Promise.all([p.waitForLoadState('networkidle'), p.locator('#p4-sidebar a', { hasText: 'Espaces de travail' }).first().click()]);
    }
    await Promise.all([p.waitForLoadState('networkidle'), p.locator('a', { hasText: 'Groupe Principal' }).first().click()]);
    await p.locator('button:has-text("Ajouter"), a:has-text("Ajouter")').first().click();
    await Promise.all([p.waitForLoadState('networkidle'), p.locator('.p4-menu.p4-open a', { hasText: 'Créer un utilisateur' }).click()]);
}

async function creer(p, identifiantSso) {
    const valeurs = { user_lastname: 'MARTIN', user_firstname: 'Paul', user_login: 'pmartin', user_sso_uid: identifiantSso,
        user_email: 'pmartin@exemple.test', user_phone: '0100000001', user_service: 'Bureau RAA', user_function: 'Rédacteur', user_city: 'Lyon' };
    for (const [nom, valeur] of Object.entries(valeurs)) if (await p.locator(`[name=${nom}]`).count()) await p.fill(`[name=${nom}]`, valeur);
    await naviguer(p, () => p.locator('button:has-text("Créer l\'utilisateur")').click());
}

(async () => {
    if (!MYSQL) { console.error('PLOOPI_SSO_MYSQL manquant : lancer la recette par tests/instance.sh sso.'); process.exit(2); }
    fs.rmSync(DOSSIER, { recursive: true, force: true });
    fs.mkdirSync(DOSSIER, { recursive: true });
    const navigateur = await chromium.launch();
    let ctx, p, avant;

    try {
        etape('Connexion nominale');
        ({ ctx, p } = await connexion(navigateur, 'jdupont'));
        ok('session ouverte au retour du portail', await connecte(p), p.url().slice(0, 60));
        ok('rattachement enregistré', sql("SELECT sso_rattachement FROM ploopi_user WHERE sso_uid = '100001'") === 'extranet');
        ok('connexion journalisée avec l\'adresse IP', sql("SELECT COUNT(*) FROM ploopi_user_action_log WHERE id_action = 25 AND id_record = 'admin' AND ip <> ''") !== '0');
        await capture(p, '01_connecte');

        etape('Profil');
        await p.click('.p4-user-btn');
        await naviguer(p, () => p.click('#tpl_profile'));
        ok('aucun champ de mot de passe', await p.locator('input[type=password]').count() === 0);
        ok('identifiant SSO en lecture seule', await p.locator('.p4-readonly', { hasText: '100001' }).count() === 1 && await p.locator('[name=user_sso_uid]').count() === 0);
        ok('rattachement affiché', await p.locator('.p4-readonly', { hasText: 'extranet' }).count() === 1);
        await capture(p, '02_profil');

        etape('Retour SSO');
        await p.click('.p4-user-btn');
        const entree = p.locator('[data-p4-open="p4-sso-logout"]');
        ok('« Retour SSO » à la place de « Déconnexion »', await entree.count() === 1 && (await entree.innerText()).includes('Retour SSO'));
        await entree.click();
        await p.waitForSelector('#p4-sso-logout.p4-open');
        ok('fenêtre d\'avertissement ouverte', await p.locator('#p4-sso-logout.p4-open').count() === 1);
        await capture(p, '03_fenetre_retour_sso');
        await naviguer(p, () => p.click('#p4-sso-logout a.p4-btn-primary'));
        ok('session applicative fermée', !(await connecte(p)) && await p.locator('text=Vous êtes déconnecté').count() === 1);
        await capture(p, '04_deconnecte');
        await p.goto(`${BASE}/admin.php`);
        ok('pas de reconnexion silencieuse', !(await connecte(p)));
        await naviguer(p, () => p.click('text=Se reconnecter'));
        ok('« Se reconnecter » rouvre la session sans ressaisie', await connecte(p));
        await ctx.close();

        etape('Refus : identifiant inconnu de Ploopi');
        avant = refus('999999 inconnu');
        ({ ctx, p } = await connexion(navigateur, 'pmartin'));
        ok('pas de session, message de refus', !(await connecte(p)) && await p.locator('text=pas autorisé').count() >= 1);
        ok('aucun formulaire de mot de passe', await p.locator('#ploopi_password').count() === 0);
        ok('refus journalisé', refus('999999 inconnu') > avant);
        await capture(p, '05_refus_inconnu');
        await ctx.close();

        etape('Refus : revendication absente');
        avant = refus('absente');
        ({ ctx, p } = await connexion(navigateur, 'cdurand'));
        ok('pas de session, message de refus', !(await connecte(p)) && await p.locator('text=pas autorisé').count() >= 1);
        ok('refus journalisé', refus('absente') > avant);
        await capture(p, '06_refus_revendication');
        await ctx.close();

        etape('Chemins de mot de passe fermés');
        ({ ctx } = await contexte(navigateur));
        let rep = await ctx.request.post(`${BASE}/admin.php`, { form: { ploopi_login: 'admin', ploopi_password: 'Adm1n!Test2026' }, maxRedirects: 0 });
        ok('identifiant et mot de passe : renvoi vers le portail', rep.status() === 302 && (rep.headers().location || '').startsWith(KC), rep.status());
        rep = await ctx.request.post(`${BASE}/admin.php?ploopi_op=ploopi_lostpassword`, { form: { ploopi_lostpassword_login: 'admin' }, maxRedirects: 0 });
        ok('mot de passe oublié : aucune réponse exploitable', (await rep.text()).trim() === '', rep.status());
        await ctx.close();

        etape('Réponse falsifiée du portail');
        avant = refus('state');
        ({ ctx, p } = await contexte(navigateur));
        await p.goto(`${BASE}/admin.php`);   // une demande d'autorisation est en cours
        await p.goto(`${BASE}/admin.php?code=faux&state=falsifie`);
        ok('refusée, pas de session', !(await connecte(p)) && await p.locator('text=pas autorisé').count() >= 1);
        ok('refus journalisé', refus('state') > avant);
        await ctx.close();

        etape('Double authentification exigée : niveau insuffisant');
        avant = refus('insuffisant');
        ({ ctx, p } = await contexte(navigateur));
        await p.goto(`${BASE}/admin.php?ploopi_sso_provider=keycloak_mfa`);
        const claims = JSON.parse(new URL(p.url()).searchParams.get('claims') || '{}');
        ok('niveau demandé au portail comme revendication essentielle', claims.id_token && claims.id_token.acr && claims.id_token.acr.essential === true, JSON.stringify(claims));
        await ctx.close();
        ({ ctx, p } = await connexion(navigateur, 'jdupont', 'keycloak_mfa'));
        ok('pas de session, message de double authentification', !(await connecte(p)) && await p.locator('text=double authentification').count() >= 1);
        ok('refus journalisé', refus('insuffisant') > avant);
        await capture(p, '07_mfa_insuffisante');
        await ctx.close();

        etape('Double authentification exigée : niveau suffisant');
        ({ ctx, p } = await connexion(navigateur, 'jdupont', 'keycloak_acr'));
        ok('session ouverte', await connecte(p));
        await ctx.close();

        etape('Fiche et création d\'un compte (ploopi4)');
        ({ ctx, p } = await connexion(navigateur, 'jdupont'));
        await ouvrirCreation(p);
        ok('champ « Identifiant SSO »', await p.locator('[name=user_sso_uid]').count() === 1);
        ok('ni mot de passe ni réglage de mot de passe', await p.locator('input[type=password], [name=user_password_validity], [name=user_password_force_update]').count() === 0);
        await creer(p, '100001');
        ok('identifiant SSO déjà attribué : refusé', await p.locator('text=/déjà attribué/').count() >= 1);
        await capture(p, '08_doublon');
        await ctx.close();
        ({ ctx, p } = await connexion(navigateur, 'jdupont'));
        await ouvrirCreation(p);
        await creer(p, '999999');
        ok('compte créé, sans mot de passe', sql("SELECT CONCAT(sso_uid, ':', password = '') FROM ploopi_user WHERE login = 'pmartin'") === '999999:1');
        await ctx.close();

        etape('Compte sans espace de travail, puis rattaché');
        ({ ctx, p } = await connexion(navigateur, 'pmartin'));
        ok('refus affiché, sans boucle de redirection', !(await connecte(p)) && await p.locator('text=Aucun espace de travail').count() === 1);
        await capture(p, '09_sans_espace');
        await ctx.close();
        sql("INSERT INTO ploopi_workspace_user (id_user, id_workspace, id_profile, adminlevel) SELECT id, 2, 0, 10 FROM ploopi_user WHERE login = 'pmartin'");
        ({ ctx, p } = await connexion(navigateur, 'pmartin'));
        ok('pmartin connecté par le SSO', await connecte(p));
        await ctx.close();

        etape('Réglages ProConnect : identifiant dans custom, rattachement depuis idp_id');
        ({ ctx, p } = await connexion(navigateur, 'jdupont', 'keycloak_proconnect'));
        ok('session ouverte (identifiant lu dans custom.matricule)', await connecte(p));
        ok('idp_id du fournisseur PASSAGE 2 traduit en « passage2 »', sql("SELECT sso_rattachement FROM ploopi_user WHERE sso_uid = '100001'") === 'passage2');
        await ctx.close();
        ({ ctx, p } = await connexion(navigateur, 'pmartin', 'keycloak_proconnect'));
        ok('autre fournisseur : rattachement par défaut « proconnect »', await connecte(p) && sql("SELECT sso_rattachement FROM ploopi_user WHERE login = 'pmartin'") === 'proconnect');
        await ctx.close();

        etape('Retour vers l\'URL du rattachement');
        param('system_sso_return_urls', `extranet = ${KC}/realms/ploopi/account`);
        ({ ctx, p } = await connexion(navigateur, 'jdupont'));
        await retourSso(p);
        ok('arrivée sur le portail du rattachement', p.url().startsWith(`${KC}/realms/ploopi/account`), p.url().slice(0, 60));
        await p.goto(`${BASE}/admin.php`);
        ok('session applicative fermée', !(await connecte(p)));
        await ctx.close();

        etape('Déconnexion complète');
        param('system_sso_return_urls', '');
        param('system_sso_logout_mode', 'logout');
        ({ ctx, p } = await connexion(navigateur, 'jdupont'));
        await retourSso(p);
        ok('retour sur l\'application après le portail', p.url().startsWith(BASE), p.url().slice(0, 60));
        await p.goto(`${BASE}/admin.php?ploopi_sso_retry=1`);
        ok('session SSO fermée : identification redemandée', await p.locator('#username').count() === 1);
        await ctx.close();
    } catch (e) {
        ok('déroulement de la recette', false, e.message.split('\n')[0]);
        if (p) await capture(p, '99_interruption').catch(() => {});
    } finally {
        try { param('system_sso_return_urls', ''); param('system_sso_logout_mode', 'return'); } catch (e) { /* base indisponible */ }
        await navigateur.close();
    }

    const echecs = controles.filter(c => !c.ok).length;
    let journal = [];
    try { journal = sql("SELECT CONCAT(timestp, ' ', id_record) FROM ploopi_user_action_log WHERE id_action = 26 AND id_record LIKE 'SSO : %' ORDER BY timestp").split('\n'); } catch (e) { /* base indisponible */ }
    fs.writeFileSync(path.join(DOSSIER, 'resultats.json'), JSON.stringify({ url: BASE, keycloak: KC, controles, refus_journalises: journal }, null, 1));
    console.log(`\n${controles.length} contrôles, ${echecs} en échec — ${DOSSIER}`);
    process.exit(echecs ? 1 : 0);
})().catch(e => { console.error(e.stack || e.message); process.exit(2); });
