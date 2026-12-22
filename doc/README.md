# Documentation de Ploopi

| Document | Pour qui | Contenu |
|---|---|---|
| [`deploiement.md`](deploiement.md) | administrateurs | installer, configurer, mettre à jour et sauvegarder une instance (manuel, Apache + MariaDB), dont la terminaison TLS (§ 5) et le raccordement facultatif à un SSO (§ 12) |
| [`../docker/LISEZMOI.md`](../docker/LISEZMOI.md) | débutants | installer Ploopi avec Docker, pas à pas |
| [`developpement.md`](developpement.md) | développeurs | environnement DDEV, organisation du dépôt, modules, tests, scripts, conventions |
| [`sessions.md`](sessions.md) | développeurs de modules | verrou de session, écritures par `ploopi\session::set()`, contexte de requête, jeton par session ; mise à niveau d'un module métier (module prêt) |
| [`sso/README.md`](sso/README.md) | administrateurs, développeurs | authentification déléguée à un SSO : OpenID Connect (ProConnect, double authentification) ou reverse proxy, cas de raccordement, configuration, comptes, exploitation ; [`sso/keycloak.md`](sso/keycloak.md) : Keycloak de développement pour la recette |
| [`habillage.md`](habillage.md) | administrateurs, développeurs | le gabarit de backoffice `ploopi3` : constats, contrat avec les modules, activation par espace, palette |
| [`ploopi4.md`](ploopi4.md) | administrateurs, développeurs | le gabarit adaptatif `ploopi4` (shell, thèmes clair et sombre, densité) et l'écran refondu des espaces de travail : contrat, organisation, apports au socle, tests |
| [`etude-ploopi4.md`](etude-ploopi4.md) | décideurs, développeurs | étude de faisabilité d'un gabarit `ploopi4` d'après la maquette ARGOS (shell responsive, thèmes, refonte de `system`) |
| [`licence.md`](licence.md) | tous | licence GPL-2.0-or-later, composants tiers, points à régler, règles pour les contributions |
| [`reference.md`](reference.md) | développeurs | référence technique détaillée : amorçage, contrôleur, ORM, droits, rendu, sécurité, pièges |
| [`../tests/README.md`](../tests/README.md) | développeurs | la suite de tests et son harnais |
