# Sécurité

## Signaler une faille

Merci de **ne pas ouvrir de ticket public** ni de pull request décrivant la faille.

Utilisez le signalement privé de GitHub : onglet *Security* du dépôt, puis
[*Report a vulnerability*](https://github.com/ovensia/ploopi/security/advisories/new).
Seuls les mainteneurs du dépôt y ont accès.

Indiquez si possible :

- la version de Ploopi et, le cas échéant, le module concerné et sa version ;
- les droits nécessaires (visiteur, utilisateur connecté, administrateur d'espace…) ;
- les étapes pour reproduire le problème et ses conséquences.

Faites vos essais sur votre propre installation, jamais sur le site d'un tiers, et
laissez le temps de publier une correction avant toute divulgation.

## Versions corrigées

Les corrections sont publiées dans la dernière version des branches `master` et
`STABLE-2.3` (série 2.3).

La **série 2.2** (branche `STABLE-2.2`) **n'est plus maintenue** et ne reçoit plus de
corrections de sécurité : passer à la série 2.3.

Une partie des corrections peut se trouver dans les modules : mettre à jour le socle **et**
chaque module installé ([`doc/deploiement.md`](doc/deploiement.md), § 9).

## Relectures de sécurité

Le code de Ploopi fait l'objet de relectures de sécurité régulières, assistées par plusieurs
modèles d'IA de deux éditeurs. Les corrections retenues sont accompagnées de tests
automatisés. Ces relectures ne remplacent pas un audit indépendant.
