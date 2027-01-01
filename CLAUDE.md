# ÉpargneFlow

ÉpargneFlow est une application de gestion d'épargne salariale (PEE, PER, intéressement, abondement), en ligne sur https://epargneflow.fr.
C'est un projet vitrine en Symfony 7.4 / PHP 8.4, construit en architecture hexagonale avec DDD, CQRS et TDD/BDD.

## Documents de référence

@docs/description-projet.md
@docs/glossaire.md

## Règles

- `Domain` et `Application` ne dépendent ni de Symfony ni de Doctrine ; Deptrac le vérifie en CI.
- Les noms de classes suivent `docs/glossaire.md`, qui fait foi, y compris face à la description du projet.
- TDD : écrire le test d'abord, avec des commits séparés (test, code, refactor) quand c'est pertinent.
- Une branche et une PR par tâche du backlog, jamais de commit direct sur `main`.
- Ne jamais fusionner une PR soi-même.
- Aucun secret dans le dépôt ; ne jamais lire ni afficher le fichier `.env` du VPS.

## Commandes

Elles s'exécutent dans le conteneur `php`, à démarrer avec `docker compose up --wait`. Il n'y a pas de Makefile.

- Tests : `docker compose exec php bin/phpunit`
- PHPStan (niveau max) : `docker compose exec php vendor/bin/phpstan analyse`
- PHP-CS-Fixer, vérifier : `docker compose exec php vendor/bin/php-cs-fixer check --diff`
- PHP-CS-Fixer, corriger : `docker compose exec php vendor/bin/php-cs-fixer fix`
- Deptrac : `docker compose exec php vendor/bin/deptrac analyse --report-uncovered --fail-on-uncovered`
