# YNOVNEWAPI

API REST du système **YNOV** — gestion des produits d'assurance, prestations,
rendez-vous (RDV), agences, partenaires et paiements.

Backend Laravel exposé sous `/api/v1`, avec une documentation interactive
générée depuis `public/assets/js/documentation.js`.

---

## Stack technique

| Composant | Technologie | Rôle |
|---|---|---|
| Framework | Laravel 10 | Structure MVC, routage, ORM, files d'attente |
| PHP | `^8.1` | Langage principal |
| Base de données | MariaDB / MySQL | Persistance (colonnes `uuid_*`, soft deletes, audit) |
| Auth | Laravel Sanctum | Authentification par token API |
| Sécurité | Google2FA, OTP | Double authentification et mots de passe à usage unique |
| Documentation API | `documentation.js` | Documentation API interactive custom |
| PDF | `laravel-dompdf`, `fpdf`/`fpdi` | Génération de documents (bordereaux, contrats) |
| Tableurs | `phpoffice/phpspreadsheet` | Import/export Excel |
| Paiements | Jeko, Wave | Paiement de primes + webhooks de confirmation |
| Signature | `signature-widget.js` | Signature électronique côté frontend |
| QR codes | `bacon/bacon-qr-code` | Génération de QR (paiements, documents) |
| Tests | PHPUnit 10, Laravel Pint | Tests unitaires/feature + formatage du code |

---

## Architecture

Le code est organisé par **contexte métier** sous le namespace `Api\Ynov` :

```
app/
├── Http/
│   ├── Controllers/Api/Ynov/     # Contrôleurs HTTP, un dossier par module
│   │   ├── Param/                #   Paramètres (villes, pays, branches, motifs...)
│   │   ├── Prestation/           #   Prestations (types, catégories, traitement)
│   │   ├── Rdv/                  #   Rendez-vous (RDV, bordereaux, calendriers, routing)
│   │   ├── EspaceClient/         #   Espace client
│   │   └── Esouscription/        #   E-souscription
│   ├── Requests/Api/Ynov/        # FormRequests : validation des entrées
│   └── Resources/Api/Ynov/       # API Resources : formatage des réponses JSON
├── Models/Api/Ynov/parameter/    # Modèles Eloquent (tables paramétrables + métier)
├── Services/Api/Ynov/            # Logique métier — les controllers restent minces
│   ├── Prestation/               #   Services prestations
│   ├── Rdv/                      #   Services RDV
│   ├── Auth/                     #   Services authentification
│   ├── Documents/                #   Génération de documents
│   └── Simulateur/               #   Simulation de contrats
├── helpers.php                   # Helpers globaux (chargés via composer "files")

routes/api.php                    # ~475 routes, toutes sous le préfixe /api/v1
public/assets/js/documentation.js # Documentation API interactive (source de vérité des exemples)
docs/                             # Documents de conception et specs métier
```

### Modules fonctionnels

- **Authentification & sécurité** — login, register, OTP (envoi/vérification),
  2FA, vérification email, questions de sécurité, freeze-check, restrictions IP,
  suivi des tentatives de connexion
- **Paramètres** — villes, pays, branches (canaux de distribution),
  motifs de traitement, jours fériés, types de produits
- **Produits** — catalogue produits, formules, association produit ↔
  type de prestation ↔ partenaire (avec documents requis et libellés
  d'affichage par partenaire)
- **Prestations** — catégories et types de prestation, impact portefeuille,
  délais de traitement, file de traitement, dashboard
- **Réseau** — partenaires, réseaux et agences. Les agences sont filtrables
  par `code_branche` (branche du réseau), `code_ville`, `code_pays`,
  `reseau_uuid` et recherche textuelle
- **Rendez-vous** — prise de RDV, affectation d'agence, bordereaux,
  calendriers, routing, dashboards temps réel, motifs de RDV
- **Paiements** — Jeko et Wave : initiation, webhooks, vérification de contrat,
  widget JS embarquable (`jeko-payment-widget.js`)
- **Signature électronique** — widget de signature (`signature-widget.js`),
  docs dans `docs/signature-widget.md`
- **Divers** — FAQ, notifications et campagnes, groupes de notifications,
  documents requis, audit logs, espace client, e-souscription

### Convention de réponse

Toutes les réponses JSON suivent un format uniforme :

```json
{
  "success": true,
  "message": "Liste des agences récupérée.",
  "code": "AGENCES_LISTED",
  "data": { ... }
}
```

Les codes suivent la convention `RESSOURCE_ACTION` :

| Code | HTTP | Usage |
|---|---|---|
| `*_LISTED` | 200 | Liste paginée |
| `*_FOUND` | 200 | Détail d'une ressource |
| `*_CREATED` | 201 | Création |
| `*_UPDATED` | 200 | Mise à jour |
| `*_DELETED` | 200 | Suppression |
| `*_TOGGLED` | 200 | Activation/désactivation |
| `VALIDATION_ERROR` | 422 | Erreur de validation |
| `*_NOT_FOUND` | 404 | Ressource introuvable |

### Conventions de code

- **Clés primaires exposées** : UUID (`uuid_produit`, `uuid_agence`, ...)
- **Soft deletes** : `deleted_at` / `deleted_by` sur la plupart des tables
- **Audit** : `created_by`, `updated_by`, `deleted_by` + table `activity_logs`
- **Relations** : exposées dans les resources via `whenLoaded` (évite le
  N+1 et permet des réponses partielles)
- **Validation** : toujours via FormRequest (`app/Http/Requests/Api/Ynov/`),
  jamais de validation inline dans les controllers
- **Logique métier** : dans les services (`app/Services/Api/Ynov/`),
  les controllers ne font que valider → appeler le service → retourner la resource

---

## Prérequis

- PHP `^8.1` avec les extensions : `mbstring`, `openssl`, `pdo_mysql`,
  `gd`, `zip`, `bcmath`, `fileinfo`
- Composer
- MariaDB ou MySQL
- Node.js (optionnel — assets frontend/Vite)

---

## Installation

```bash
# 1. Dépendances PHP
composer install

# 2. Configuration
cp .env.example .env
php artisan key:generate

# 3. Base de données — renseigner dans .env :
#    DB_CONNECTION=mysql
#    DB_HOST=127.0.0.1
#    DB_DATABASE=ynov
#    DB_USERNAME=root
#    DB_PASSWORD=

# 4. Migrations & seeders
php artisan migrate --seed

# 5. Lancer le serveur de dev
php artisan serve
```

L'API est alors disponible sur `http://localhost:8000/api/v1`.

Pour la documentation interactive : ouvrir la page de documentation
l'application (voir routes `/api/documentation` ou le fichier
`public/assets/js/documentation.js`).

---

## Tests & qualité du code

```bash
php artisan test              # PHPUnit (tests/Unit + tests/Feature)
./vendor/bin/pint             # Laravel Pint — formate le code
./vendor/bin/pint --test      # Vérifie sans corriger
```

---

## Documentation API

La documentation de l'API est définie dans
**`public/assets/js/documentation.js`** — c'est le fichier à mettre à jour
à **chaque** modification d'endpoint (nouveau endpoint, paramètre ajouté,
format de réponse changé).

Structure d'une entrée :

```js
{
    method: 'get',                    // get | post | put | patch | delete
    path: '/agences',                 // chemin relatif à /api/v1
    summary: 'Liste des agences',
    description: '...',
    queryParams: [...],               // paramètres d'URL
    bodyParams: [...],                // corps de requête (POST/PUT/PATCH)
    responses: { 200: {...}, 422: {...} }
}
```

---

## Branches & déploiement

Le projet utilise une chaîne de branches :

```
devdeploy  →  testdeploy  →  main
 (dev)         (préprod)      (prod)
```

- **`devdeploy`** — branche de travail, les commits et les merges partent d'ici
- **`testdeploy`** — pré-production, reçoit les merges depuis `devdeploy`
- **`main`** — production, reçoit les merges depuis `testdeploy`

### Bonnes pratiques

- Toujours travailler sur `devdeploy` ; ne jamais committer directement
  sur `testdeploy` ou `main`
- Avant de merger : `git pull --rebase origin devdeploy` pour récupérer
  le travail des autres devs
- Les merges vers `testdeploy`/`main` doivent être des fast-forward ou
  des merges propres — pas de `-X ours`/`-X theirs` (écraserait le travail
  des collègues silencieusement)
- En cas de conflit : résolution manuelle, fichier par fichier

---

## Structure des dossiers

| Dossier | Rôle |
|---|---|
| `app/Http/Controllers/Api/Ynov/` | Contrôleurs par module métier |
| `app/Http/Requests/Api/Ynov/` | Validation des entrées (FormRequests) |
| `app/Http/Resources/Api/Ynov/` | Formatage des réponses (API Resources) |
| `app/Models/Api/Ynov/parameter/` | Modèles Eloquent |
| `app/Services/Api/Ynov/` | Logique métier par module |
| `routes/api.php` | Définition de toutes les routes `/api/v1` |
| `public/assets/js/documentation.js` | Documentation API interactive |
| `docs/` | Documents de conception et specs métier |
| `database/` | Migrations, seeders, factories |
| `tests/` | Tests PHPUnit (Unit + Feature) |

---

## Licence

Projet propriétaire — usage interne YNOV.
