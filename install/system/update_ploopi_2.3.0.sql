-- Authentification déléguée à un SSO (OpenID Connect ou Reverse Proxy)
--
-- sso_uid          : identifiant porté par le SSO (matricule de l'utilisateur chez
--                    le fournisseur d'identité). C'est la clé d'appariement entre
--                    l'identité transmise par le SSO et le compte Ploopi.
-- sso_rattachement : dernier rattachement connu (intranet, extranet, federation...), alimenté
--                    à chaque connexion et utilisé pour proposer le retour vers le
--                    portail d'origine de l'utilisateur.
--
-- L'index sur sso_uid n'est volontairement PAS unique : la convention du schéma
-- Ploopi est NOT NULL DEFAULT '', et MySQL refuserait plusieurs chaînes vides dans
-- un index unique, ce qui interdirait de créer plus d'un compte sans identifiant SSO
-- (comptes techniques, installation mixte, reprise progressive). L'unicité est donc
-- contrôlée applicativement à l'enregistrement, exactement comme elle l'est déjà
-- pour le champ login dans le module system.

-- Les colonnes sso_uid, sso_rattachement et leur index sont ajoutés par
-- ploopi\schema::upgrade() avant ce fichier, de façon rejouable (MySQL
-- n'accepte pas ADD COLUMN IF NOT EXISTS). Équivalent manuel :
--   ALTER TABLE `ploopi_user` ADD `sso_uid` VARCHAR(255) NOT NULL DEFAULT '';
--   ALTER TABLE `ploopi_user` ADD `sso_rattachement` VARCHAR(64) NOT NULL DEFAULT '';
--   ALTER TABLE `ploopi_user` ADD INDEX `sso_uid` (`sso_uid`);
--   ALTER TABLE `ploopi_user_action_log` ADD INDEX `timestp` (`timestp`);

-- Message affiché à un utilisateur authentifié sur le SSO mais sans droits sur l'application
INSERT IGNORE INTO `ploopi_param_type` (`id_module_type`, `name`, `default_value`, `public`, `description`, `label`) VALUES
('1', 'system_sso_message_noaccess', 'Vous n''êtes pas autorisé à accéder à cette application. Rapprochez-vous de l''administrateur du site pour demander des droits de connexion.', '0', 'Affiché lorsque l''utilisateur est authentifié sur le SSO mais qu''aucun compte ne lui correspond, ou que son identifiant SSO n''est pas renseigné.', 'SSO : message affiché en l''absence de droits');
INSERT IGNORE INTO `ploopi_param_default` (`id_module`, `name`, `value`, `id_module_type`) VALUES
('1', 'system_sso_message_noaccess', 'Vous n''êtes pas autorisé à accéder à cette application. Rapprochez-vous de l''administrateur du site pour demander des droits de connexion.', '1');

-- Comportement de la déconnexion
INSERT IGNORE INTO `ploopi_param_type` (`id_module_type`, `name`, `default_value`, `public`, `description`, `label`) VALUES
('1', 'system_sso_logout_mode', 'return', '0', 'return : seule la session applicative est fermée, l''utilisateur se voit proposer un retour vers son portail SSO. logout : la session SSO est fermée elle aussi.', 'SSO : comportement de la déconnexion');
INSERT IGNORE INTO `ploopi_param_default` (`id_module`, `name`, `value`, `id_module_type`) VALUES
('1', 'system_sso_logout_mode', 'return', '1');
INSERT IGNORE INTO `ploopi_param_choice` (`id_module_type`, `name`, `value`, `displayed_value`) VALUES
(1, 'system_sso_logout_mode', 'return', 'Retour SSO (ferme la seule session applicative)'),
(1, 'system_sso_logout_mode', 'logout', 'Déconnexion complète (ferme aussi la session SSO)');

-- URL de retour vers le portail, une par rattachement.
-- Une ligne par entrée, au format « rattachement = URL ». La clé « * » sert de valeur par défaut.
INSERT IGNORE INTO `ploopi_param_type` (`id_module_type`, `name`, `default_value`, `public`, `description`, `label`) VALUES
('1', 'system_sso_return_urls', '', '0', 'Une ligne par rattachement, au format « rattachement = URL ». La clé « * » sert de valeur par défaut. Exemple : intranet = https://portail1.sso.example.org/', 'SSO : URL de retour par rattachement');
INSERT IGNORE INTO `ploopi_param_default` (`id_module`, `name`, `value`, `id_module_type`) VALUES
('1', 'system_sso_return_urls', '', '1');

-- Durée de conservation du journal des actions (connexions, refus SSO…), en mois.
-- 0 : aucune purge. Purge par le cron du module system (modules/system/cron.php).
INSERT IGNORE INTO `ploopi_param_type` (`id_module_type`, `name`, `default_value`, `public`, `description`, `label`) VALUES
('1', 'system_actionlog_retention', '0', '0', 'Nombre de mois pendant lesquels le journal des actions (connexions, refus d''accès…) est conservé ; 0 : conservation illimitée. Les traces d''authentification sont à garder au moins un an (ANSSI AUTH.3), trois ans pour un certains raccordements SSO.', 'Journal des actions : durée de conservation (mois)');
INSERT IGNORE INTO `ploopi_param_default` (`id_module`, `name`, `value`, `id_module_type`) VALUES
('1', 'system_actionlog_retention', '0', '1');

-- Métabase : champs SSO exposés comme les autres champs de ploopi_user
INSERT IGNORE INTO `ploopi_mb_field` (`tablename`, `name`, `label`, `type`, `visible`, `id_module_type`) VALUES
('ploopi_user', 'sso_uid', 'sso_uid', 'varchar(255)', 1, 1),
('ploopi_user', 'sso_rattachement', 'sso_rattachement', 'varchar(64)', 1, 1);

UPDATE `ploopi_module_type` SET `version` = '2.3.0', `date` = '20261123000000' WHERE `id` = 1;
