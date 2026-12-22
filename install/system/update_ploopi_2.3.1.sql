-- 2.3.1
-- Appariement des comptes SSO sur le couple (portail, identifiant)
--
-- sso_provider : portail auquel le compte est lié (option « portail » du fournisseur OIDC,
--                à défaut sa clé dans _PLOOPI_AUTH_PROVIDERS ; « proxy » en Reverse Proxy).
--                La clé d'appariement est le couple (sso_provider, sso_uid) : un même
--                identifiant publié par deux portails désigne deux comptes. Vide : compte
--                lié au portail de sa première connexion.

-- La colonne est ajoutée par ploopi\schema::upgrade() avant ce fichier, de façon
-- rejouable (MySQL n'accepte pas ADD COLUMN IF NOT EXISTS) ; avec un seul portail
-- déclaré, les comptes SSO existants y sont liés d'office. Équivalent manuel :
--   ALTER TABLE `ploopi_user` ADD `sso_provider` VARCHAR(64) NOT NULL DEFAULT '';
--   UPDATE `ploopi_user` SET `sso_provider` = '<portail>' WHERE `sso_provider` = '' AND `sso_uid` <> '';

-- Métabase
INSERT IGNORE INTO `ploopi_mb_field` (`tablename`, `name`, `label`, `type`, `visible`, `id_module_type`) VALUES
('ploopi_user', 'sso_provider', 'sso_provider', 'varchar(64)', 1, 1);

UPDATE `ploopi_module_type` SET `version` = '2.3.1', `date` = '20261213000000' WHERE `id` = 1;
