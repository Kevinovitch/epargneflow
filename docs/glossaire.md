# Glossaire du langage ubiquitaire

Ce glossaire fixe la correspondance entre les termes métier de l'épargne salariale, en français, et leurs noms dans le code : le code est en anglais, ce fichier fait foi.

## SharedKernel

| Terme métier (FR) | Nom dans le code (EN) | Définition | Type |
| --- | --- | --- | --- |
| Montant | `Money` | Somme d'argent exprimée en centimes entiers dans une devise donnée. | Value object |
| Devise | `Currency` | Unité monétaire dans laquelle un montant est exprimé. | Value object |
| Pourcentage | `Percentage` | Taux appliqué à un montant, par exemple pour calculer un abondement ou un plafond. | Value object |
| Horloge | `Clock` | Source de la date et de l'heure courantes, remplaçable par une horloge figée dans les tests. | Port |
| Événement de domaine | `DomainEvent` | Fait métier daté qui s'est produit dans le domaine et que les autres contextes peuvent écouter. | Événement (contrat commun) |
| Identifiant | `Identifier` | Valeur unique et typée qui désigne un agrégat ou une entité, par exemple `CompanyId`. | Value object |

## PlansAndAccounts

| Terme métier (FR) | Nom dans le code (EN) | Définition | Type |
| --- | --- | --- | --- |
| Entreprise cliente | `Company` | Entreprise qui propose un ou plusieurs plans d'épargne salariale à ses salariés. | Agrégat |
| Salarié | `Employee` | Personne employée par une entreprise cliente, qu'elle référence par `CompanyId`, et titulaire d'un compte par plan. | Agrégat |
| Type de plan (PEE, PER) | `PlanType` | Dispositif d'épargne dont relève un plan : le PEE, bloqué 5 ans, ou le PER, bloqué jusqu'à la retraite. | Value object |
| Compte d'épargne | `EmployeeAccount` | Compte d'un salarié dans un plan, qui enregistre ses versements et l'abondement reçu. | Agrégat |
| Versement volontaire | `VoluntaryPayment` | Somme que le salarié verse de sa propre initiative sur son compte d'épargne. | Entité (agrégat `EmployeeAccount`) |
| Abondement | `MatchingContribution` | Somme que l'entreprise ajoute au versement du salarié, selon la règle d'abondement du plan. | Entité (agrégat `EmployeeAccount`) |
| Règle d'abondement | `MatchingContributionRule` | Taux et plafond fixés par l'entreprise pour calculer l'abondement d'un plan. | Value object |
| Plafonds réglementaires | `RegulatoryCeilings` | Limites légales applicables aux versements et à l'abondement, lues dans la configuration. | Value object |
| PASS (plafond annuel de la Sécurité sociale) | `PASS` | Montant de référence fixé chaque année par les pouvoirs publics, qui sert à calculer les plafonds d'abondement. | Value object |
| Date de disponibilité | `AvailabilityDate` | Date à partir de laquelle une somme épargnée peut être retirée sans motif particulier. | Value object |
| Déblocage anticipé | `EarlyRelease` | Motif et date d'un retrait autorisé par la loi avant la date de disponibilité. | Value object (bonus) |

Les éléments marqués « bonus » sont hors du périmètre initial.

## Operations

| Terme métier (FR) | Nom dans le code (EN) | Définition | Type |
| --- | --- | --- | --- |
| Campagne d'intéressement | `ProfitSharingCampaign` | Période ouverte par une entreprise pendant laquelle ses salariés choisissent, avant une date limite, de percevoir ou de placer leur intéressement. | Agrégat |
| Affectation de l'intéressement | `ProfitSharingAllocation` | Montant d'intéressement attribué à un salarié dans une campagne, avec le choix qu'il en fait. | Entité (agrégat `ProfitSharingCampaign`) |
| Ordre d'investissement | `InvestmentOrder` | Demande d'investir un montant dans un fonds, exécutée une seule fois à une valeur liquidative postérieure à sa création. | Agrégat |
| Répartition entre fonds | `AllocationChoice` | Répartition, choisie par le salarié, d'une somme à investir entre les fonds proposés par son plan. | Value object |

## FundsValuation

| Terme métier (FR) | Nom dans le code (EN) | Définition | Type |
| --- | --- | --- | --- |
| Fonds (FCPE) | `Fund` | Fonds commun de placement d'entreprise dans lequel l'épargne des salariés est investie. | Agrégat |
| Valeur liquidative (VL) | `NetAssetValue` | Prix d'une part d'un fonds à une date donnée. | Value object |
| Part | `Units` | Quantité, éventuellement fractionnaire, d'un fonds détenue sur un compte. | Value object |

## Pièges de traduction

- **Intéressement** se traduit par *profit-sharing*, jamais par *interest*, qui signifie intérêts financiers.
- **Abondement** se traduit par *matching contribution*.
- **PEE, PER et PASS** restent en français dans le code, car ce sont des dispositifs propres au droit français.
