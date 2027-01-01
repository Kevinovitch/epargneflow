# ÉpargneFlow — Description du projet (architecture hexagonale)

21 nov. 2026 · @Kevin Tutala

Construis « ÉpargneFlow », une application Symfony 7 / PHP 8.4 de gestion d'épargne salariale (PEE, PER, intéressement, abondement), dont l'architecture hexagonale est la colonne vertébrale. Le but est de démontrer une maîtrise concrète de l'hexagonale, du DDD, du CQRS et du TDD/BDD sur un domaine métier réaliste.

C'est un produit fini et en ligne, pas un prototype : vraie base MySQL, vrai bus RabbitMQ, vraie CI/CD, URL publique et dépôt GitHub public. Le périmètre reste volontairement resserré pour être livré vite, mais chaque fonctionnalité livrée est complète et testée.

## Contexte métier

Un gestionnaire d'épargne salariale tient les comptes des salariés de ses entreprises clientes. Aujourd'hui, les données arrivent par fichiers et ressaisies : salariés, montants d'intéressement, versements. ÉpargneFlow automatise ce flux de bout en bout en recevant ces données par API.

**Acteurs**

- **Entreprise cliente** : appelle l'API pour déclarer ses salariés et ses campagnes d'intéressement.
- **Salarié (épargnant)** : fait des versements, choisit l'affectation de son intéressement, consulte son épargne.
- **Gestionnaire** : configure les entreprises, les plans et les fonds, suit les opérations.

**Règles métier retenues (simplifiées, toutes paramétrables)**

- Un salarié a un compte par plan : PEE (bloqué 5 ans) et PER (bloqué jusqu'à la retraite).
- Les versements volontaires sur le PEE sont plafonnés à 25 % de la rémunération annuelle brute.
- L'abondement employeur suit le règlement du plan (ex. 100 % jusqu'à 500 €), ne dépasse pas 3 fois le versement du salarié et respecte un plafond annuel exprimé en % du PASS (8 % PEE, 16 % PER).
- Chaque versement est investi dans un ou plusieurs FCPE et converti en parts à la prochaine valeur liquidative (VL).
- Intéressement : le salarié choisit entre percevoir ou placer avant une date limite ; sans choix, le montant est placé sur le PEE.

Hors fiscalité et prélèvements sociaux. Les valeurs de plafonds sont à vérifier pour l'année en cours et stockées en configuration, jamais en dur dans le code.

## Architecture hexagonale : la colonne vertébrale

Le métier ne dépend de rien : ni Symfony, ni Doctrine, ni RabbitMQ. Toutes les dépendances pointent vers le domaine, et chaque technologie se branche par un adapter derrière un port. Cette règle n'est pas déclarative : elle est vérifiée à chaque commit par la CI.

```mermaid
flowchart LR
    subgraph primary["Adapters primaires"]
        rest["API REST"]
        cli["CLI"]
        consumers["Consumers RabbitMQ"]
    end

    subgraph application["Application"]
        domain["Domain"]
    end

    subgraph secondary["Adapters secondaires"]
        doctrine["Doctrine / MySQL"]
        publisher["Publisher RabbitMQ"]
        payroll["Client HTTP de paie"]
        nav["Fournisseur de VL"]
        mailer["Mailer SMTP"]
    end

    rest --> application
    cli --> application
    consumers --> application
    domain ~~~ doctrine
    doctrine --> application
    domain ~~~ publisher
    publisher --> application
    domain ~~~ payroll
    payroll --> application
    domain ~~~ nav
    nav --> application
    domain ~~~ mailer
    mailer --> application
```

Les adapters de gauche pilotent l'application, ceux de droite sont pilotés par elle ; dans les deux cas, la flèche de dépendance entre dans l'hexagone et jamais n'en sort.

**Les trois couches**

| Couche | Contient | Peut dépendre de |
| --- | --- | --- |
| Domain | Agrégats, entités, value objects, événements de domaine, services de domaine, interfaces de repository | Rien (PHP pur) |
| Application | Cas d'usage : commandes, requêtes et leurs handlers, ports secondaires (Clock, Notifier, NavProvider…) | Domain |
| Infrastructure | Adapters : contrôleurs HTTP, commandes CLI, consumers RabbitMQ, repositories Doctrine, clients HTTP, mailer | Application et Domain |

**Ports et adapters**

- **Ports primaires (côté pilotant)** : les cas d'usage, appelés via un bus de commandes et un bus de requêtes. Trois adapters les pilotent : l'API REST, la CLI (cron de clôture, import de VL) et les consumers RabbitMQ.
- **Ports secondaires (côté piloté)** : `EmployeeAccountRepository`, `OperationRepository`, `FundNavProvider`, `CompanyPayrollGateway`, `Notifier`, `EventPublisher`, `Clock`, `IdGenerator`.
- **Deux adapters par port critique** : une version en mémoire pour les tests, une version réelle pour la prod (Doctrine, HTTP, RabbitMQ, SMTP). Changer d'adapter se fait dans `services.yaml`, sans toucher au métier.

**Bounded contexts**

- **Plans & Comptes** : entreprises, plans, règles d'abondement, salariés et leurs comptes.
- **Opérations** : versements, abondement, campagnes d'intéressement, ordres d'investissement.
- **Fonds & Valorisation** : FCPE, valeurs liquidatives, valorisation des encours.

Les contextes communiquent uniquement par événements de domaine publiés sur RabbitMQ, jamais par appel direct d'un repository d'un autre contexte.

**CQRS**

- Côté écriture : une commande, un handler, un agrégat chargé et sauvegardé, des événements émis.
- Côté lecture : des projections (tables `rm_*`) mises à jour par les événements, lues par des requêtes SQL directes sans passer par les agrégats.
- Deux bus Symfony Messenger distincts (`command.bus`, `query.bus`) plus un `event.bus` asynchrone. Les événements passent par une table outbox pour ne jamais être perdus entre la base et RabbitMQ.

**Arborescence**

```
src/
  PlansAndAccounts/
    Domain/          # Employee, Plan, MatchingContributionRule, Money, PlanType…
    Application/
      Command/       # EnrollEmployee, ConfigurePlan…
      Query/         # GetEmployeeSavings…
      Port/          # interfaces des ports secondaires
    Infrastructure/
      Http/          # contrôleurs (adapters primaires)
      Persistence/   # Doctrine + InMemory (adapters secondaires)
  Operations/        # même découpage
  FundsValuation/    # même découpage
  SharedKernel/      # Money, Clock, AggregateRoot, DomainEvent
tests/
  Unit/              # domaine, TDD
  Acceptance/        # Behat, adapters en mémoire
  Integration/       # adapters réels contre MySQL et RabbitMQ
```

**Garde-fous vérifiés par la CI**

- Deptrac interdit tout `use Symfony\`, `Doctrine\` ou `Infrastructure\` dans `Domain/` et `Application/`.
- Le mapping Doctrine est en XML dans `Infrastructure/`, donc aucune annotation ni attribut ORM dans le domaine.
- La suite Behat tourne entièrement sur les adapters en mémoire, sans noyau Symfony ni base : c'est la preuve que le métier vit seul.
- Chaque choix structurant est tracé dans un ADR (`docs/adr/`) : hexagonale, découpage en contextes, outbox, Money en centimes.

## Flows principaux

L'application est API-first : chaque flow est un cas d'usage de la couche Application, exposé par l'API REST et couvert par un scénario Behat. Une petite interface Twig sert le back-office et l'espace salarié.

1. **Authentification et rôles**
   - Entreprises clientes : clé d'API par entreprise, échangée contre un JWT.
   - Salariés et gestionnaires : connexion email + mot de passe, JWT.
   - Trois rôles : `ROLE_COMPANY` (son entreprise uniquement), `ROLE_EMPLOYEE` (ses comptes uniquement), `ROLE_MANAGER` (accès total).
2. **Configuration d'une entreprise (gestionnaire)**
   - Crée l'entreprise, ouvre ses plans PEE et PER.
   - Définit la règle d'abondement de chaque plan (taux, plafond) et la liste des fonds proposés.
3. **Import des salariés par l'API cliente**
   - `POST /api/companies/{id}/employees` en lot, avec une clé d'idempotence : un renvoi du même lot ne crée aucun doublon.
   - Réponse `202 Accepted` ; le lot est traité en asynchrone via RabbitMQ, chaque salarié reçoit un compte par plan.
4. **Versement volontaire et abondement**
   - Le salarié verse un montant et choisit sa répartition entre fonds.
   - Le domaine vérifie le plafond de 25 %, calcule l'abondement selon la règle du plan et émet `VoluntaryPaymentRecorded` puis `MatchingContributionGranted`.
   - Un ordre d'investissement est créé par fonds, en statut « en attente de VL ».
5. **Campagne d'intéressement**
   - L'entreprise envoie par API le montant de chaque salarié et une date limite de choix.
   - Le salarié choisit : percevoir, placer sur le PEE, placer sur le PER, ou répartir.
   - À la date limite, une commande CLI planifiée clôture la campagne et place sur le PEE les montants sans choix.
6. **Valorisation quotidienne**
   - Import des VL du jour via le port `FundNavProvider` (adapter fichier CSV ou API simulée).
   - Les ordres en attente sont exécutés : montant converti en parts, événement `InvestmentOrderExecuted`.
   - Les projections d'encours sont recalculées.
7. **Consultation (côté lecture)**
   - Salarié : son épargne par plan et par fonds, la part disponible et la part bloquée avec sa date de déblocage, l'historique de ses opérations.
   - Entreprise : synthèse par plan, total abondé sur l'année, avancement de la campagne d'intéressement.
   - Gestionnaire : tableau de bord des opérations (en attente, exécutées, en erreur) et des messages en échec dans la dead letter queue.
8. **Notifications**
   - Email au salarié à chaque opération exécutée, et rappel 3 jours avant la date limite d'une campagne.
   - Envoyés par le port `Notifier`, déclenchés par les événements de domaine, jamais depuis un handler de commande.

## Modèle de données

Le modèle se lit en deux temps : le modèle de domaine (en PHP pur) d'abord, puis les tables qui le persistent. Les tables sont un détail d'infrastructure : elles découlent du domaine, jamais l'inverse.

**Agrégats (côté écriture)**

| Agrégat | Contexte | Invariants protégés | Événements émis |
| --- | --- | --- | --- |
| `Company` | Plans & Comptes | Un seul plan de chaque type ; règle d'abondement dans les plafonds légaux | `CompanyRegistered`, `PlanOpened` |
| `EmployeeAccount` | Plans & Comptes | Un compte par salarié et par plan ; versements de l'année ≤ 25 % de la rémunération ; abondement cumulé ≤ plafond annuel | `EmployeeEnrolled`, `VoluntaryPaymentRecorded`, `MatchingContributionGranted` |
| `ProfitSharingCampaign` | Opérations | Choix possible uniquement avant la date limite ; somme des affectations = montant attribué | `ProfitSharingCampaignOpened`, `ProfitSharingAllocationChosen`, `ProfitSharingCampaignClosed` |
| `InvestmentOrder` | Opérations | Exécuté une seule fois, à une VL datée d'après sa création | `InvestmentOrderPlaced`, `InvestmentOrderExecuted` |
| `Fund` | Fonds & Valorisation | Une seule VL par fonds et par jour, strictement positive | `FundNavPublished` |

**Value objects**

- `Money` : montant en centimes (entier) + devise, aucune opération en float.
- `Units` : nombre de parts à 4 décimales, calculé avec `brick/math`.
- `Percentage`, `PlanType` (PEE, PER), `MatchingContributionRule`, `NetAssetValue`, `AvailabilityDate`, `AllocationChoice`.
- Identifiants typés : `CompanyId`, `EmployeeId`, `AccountId`, `FundId` (UUID v7).

**Tables côté écriture (MySQL)**

- `companies` (id, nom, siren, clé d'API hachée)
- `plans` (id, company\_id, type, taux\_abondement, plafond\_abondement, date\_ouverture)
- `plan_funds` (plan\_id, fund\_id)
- `employees` (id, company\_id, nom, email, rémunération\_annuelle)
- `accounts` (id, employee\_id, plan\_id)
- `operations` (id, account\_id, type : versement / abondement / intéressement, montant, date, statut)
- `investment_orders` (id, operation\_id, fund\_id, montant, parts, date\_vl, statut)
- `funds` (id, code ISIN, nom, profil de risque) et `fund_navs` (fund\_id, date, vl)
- `profit_sharing_campaigns` (id, company\_id, date\_limite, statut) et `profit_sharing_allocations` (campaign\_id, employee\_id, montant, choix)
- `outbox_messages` (id, type, payload, date, publié\_le) et `idempotency_keys` (clé, réponse, date)

**Tables côté lecture (projections)**

- `rm_employee_savings` (employee\_id, plan, fonds, parts, valeur, part disponible, part bloquée, date de déblocage)
- `rm_operations_history` (employee\_id, date, libellé, montant, statut)
- `rm_company_dashboard` (company\_id, plan, encours total, abondement de l'année, avancement campagne)

Les projections peuvent être supprimées et reconstruites à tout moment en rejouant les événements (`bin/console app:projections:rebuild`).

## Sécurité

Chaque acteur ne voit que ses propres données, et ce cloisonnement est testé comme une règle métier.

- **Cloisonnement multi-entreprise** : chaque requête et chaque commande porte le `CompanyId` de l'appelant, et les repositories filtrent dessus. Des tests d'acceptation vérifient qu'une entreprise A reçoit une 404 sur un salarié de l'entreprise B.
- **Autorisations** : des Voters Symfony dans l'adapter HTTP (`ROLE_COMPANY`, `ROLE_EMPLOYEE`, `ROLE_MANAGER`) ; le domaine ignore tout de la sécurité HTTP.
- **Secrets** : clés d'API stockées hachées ; secrets applicatifs dans le coffre Symfony ou en variables d'environnement, jamais dans Git.
- **API** : limitation de débit (`symfony/rate-limiter`) sur les endpoints entreprises, clés d'idempotence sur toutes les écritures, validation des entrées à la frontière (DTO + Validator) et invariants revérifiés dans le domaine.
- **Traçabilité** : chaque opération financière conserve ses événements horodatés (qui, quoi, quand), consultables par le gestionnaire.
- **Données personnelles** : uniquement des données fictives (Faker), minimales ; page RGPD dans le README.
- **Serveur** : seuls les ports 22, 80 et 443 sont ouverts ; MySQL et RabbitMQ restent sur le réseau Docker interne ; SSH par clé uniquement, fail2ban, mises à jour automatiques, HTTPS automatique.

## Intégrations

Chaque intégration est un adapter derrière un port, avec son double en mémoire pour les tests.

| Intégration | Port | Adapter prod | Adapter test |
| --- | --- | --- | --- |
| MySQL 8.4 | Repositories | Doctrine ORM, mapping XML | InMemory |
| RabbitMQ | `EventPublisher`, bus async | Symfony Messenger (AMQP), retries + dead letter queue | Bus synchrone |
| API de paie de l'entreprise (simulée) | `CompanyPayrollGateway` | Client HTTP Symfony vers une fausse API (WireMock) | Stub |
| Valeurs liquidatives | `FundNavProvider` | Fichier CSV quotidien ou endpoint HTTP simulé | VL fixes |
| Emails | `Notifier` | Symfony Mailer (SMTP) ; Mailpit en local | Notifier qui enregistre les messages |
| Horloge | `Clock` | Horloge système | Horloge figée, pour tester les dates limites |
| Documentation API | — | OpenAPI via NelmioApiDocBundle, Swagger UI publique | — |

**Bonus si le temps le permet** : un second adapter de lecture sur ClickHouse pour les statistiques des opérations. Il implémente le même port que l'adapter MySQL, ce qui démontre en direct l'intérêt de l'hexagonale.

Pas d'API Platform : des contrôleurs fins qui traduisent la requête HTTP en commande. Cela garde le framework hors du métier.

## Design

Le vrai « produit », c'est le dépôt : il doit se comprendre en 5 minutes. L'interface, elle, reste sobre et secondaire (Twig « à la marge »).

- **Interface** : style financier rassurant (bleu marine, blanc, une couleur d'accent), lisible, responsive. Trois écrans : espace salarié (mon épargne, verser, choisir mon intéressement), tableau de bord entreprise, back-office gestionnaire.
- **API** : Swagger UI en ligne, réponses d'erreur au format Problem Details (RFC 9457), noms de ressources en anglais cohérents avec le code.
- **README** : schéma de l'hexagone, carte des bounded contexts, lancement en une commande (`make start`), comptes de démo, liens vers l'app, Swagger et la CI.
- **Langage ubiquitaire** : un glossaire français → anglais (abondement → matching contribution, intéressement → profit-sharing, VL → NAV) appliqué partout dans le code.
- **Historique Git** : commits courts et lisibles, où l'on voit le cycle TDD (test rouge, puis code vert, puis refactor).

## États initiaux

Dès la première connexion, les données racontent une histoire. Elles sont chargées par une commande `make seed` qui passe par les cas d'usage (pas d'insertion SQL directe), pour que les fixtures respectent les mêmes invariants que la prod.

- 3 entreprises fictives : une TPE, une PME et une ETI, chacune avec un PEE et un PER.
- 4 FCPE (monétaire, obligataire, diversifié, actions) avec 90 jours d'historique de VL.
- 25 salariés répartis entre les entreprises, avec des encours variés.
- Une soixantaine d'opérations : versements, abondements, intéressement, dont quelques ordres en attente de VL.
- 1 campagne d'intéressement ouverte dont la date limite tombe dans 5 jours, avec une partie des salariés sans choix.
- 1 message en échec dans la dead letter queue, pour montrer sa reprise depuis le back-office.
- 3 comptes de démo (gestionnaire, entreprise, salarié) et une clé d'API de démo, listés dans le README.

**Scénario de démo (environ 5 minutes)** : un salarié verse 200 € → l'abondement est calculé → l'ordre attend sa VL → import de la VL du jour → parts visibles dans l'espace salarié. Puis on montre le test Behat du même scénario et l'adapter en mémoire qui le fait tourner.

## Qualité, tests et déploiement

La pyramide de tests suit l'hexagone : beaucoup de tests sur le domaine, des scénarios métier sur l'application, peu de tests lents sur les adapters.

| Niveau | Outil | Cible | Ce qui est prouvé |
| --- | --- | --- | --- |
| Unitaire (TDD) | PHPUnit | Domain | Règles d'abondement, plafonds, conversion en parts, dates de déblocage |
| Acceptation (BDD) | Behat, features en français | Application + adapters en mémoire | Les 8 flows, décrits en Gherkin lisible par le métier |
| Intégration | PHPUnit | Adapters Doctrine, AMQP, HTTP | Chaque adapter réel respecte le contrat de son port (même suite de tests que l'adapter en mémoire) |
| API | PHPUnit + client HTTP | Contrôleurs | Codes HTTP, sécurité, cloisonnement entre entreprises |
| Architecture | Deptrac | Tout `src/` | Le domaine ne dépend d'aucun framework |

PHPStan au niveau maximum, PHP-CS-Fixer, et en bonus Infection (tests de mutation) sur le domaine.

**Pipeline GitHub Actions**

1. Lint et analyse statique (PHP-CS-Fixer, PHPStan, Deptrac).
2. Tests unitaires et Behat (rapides, sans base).
3. Tests d'intégration avec MySQL et RabbitMQ en services CI.
4. Build de l'image Docker, publiée sur GitHub Container Registry.
5. Sur la branche `main` uniquement : déploiement SSH sur le VPS OVHcloud, migrations Doctrine, redémarrage du worker, vérification d'un endpoint `/health`.

**Production (VPS OVHcloud, 4 Go de RAM minimum)**

- Docker Compose avec 4 services : `app` (FrankenPHP, PHP 8.4, HTTPS automatique), `worker` (`messenger:consume`), `mysql`, `rabbitmq`.
- Sauvegarde quotidienne de MySQL, logs JSON consultables, en bonus Sentry pour les erreurs.

## Périmètre et ordre de construction

Pour livrer vite, on construit d'abord le cœur métier testé et en ligne, puis on élargit. Chaque étape se termine déployée, ce qui permet de montrer le projet à tout moment.

1. **Socle** : squelette Symfony 7 + PHP 8.4, Docker Compose, CI (lint, PHPStan, Deptrac), déploiement OVH d'une page `/health`.
2. **Domaine en TDD** : `Money`, `EmployeeAccount`, règles d'abondement et plafonds, sans aucune base de données.
3. **Premier flow de bout en bout** : versement volontaire + abondement (flow 4), Behat sur adapters en mémoire, puis adapters Doctrine et endpoint REST.
4. **Asynchrone** : outbox, RabbitMQ, ordres d'investissement, import des VL et exécution (flow 6).
5. **Côté lecture** : projections et endpoints de consultation (flow 7).
6. **API cliente** : authentification, import des salariés avec idempotence, cloisonnement (flows 1 et 3).
7. **Intéressement** : campagne, choix, clôture planifiée (flow 5), notifications (flow 8).
8. **Finition** : écrans Twig, fixtures, README, ADR, scénario de démo.

**Bonus, seulement si le temps le permet** : adapter ClickHouse, Infection, Sentry, demande de déblocage anticipé.

**Hors périmètre** : fiscalité et prélèvements sociaux, paiements réels, KYC, arbitrages entre fonds, multi-devises, Event Sourcing complet (les événements sont publiés et conservés, mais l'état reste stocké en tables).

Les étapes 1 à 5 suffisent déjà à démontrer hexagonale, DDD, CQRS, TDD/BDD et RabbitMQ : c'est le minimum à avoir en ligne pour une première version démontrable.
