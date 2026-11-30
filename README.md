<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/saadrent-logo-dark.svg">
    <img src="docs/assets/saadrent-logo.svg" width="280" alt="SaadRent">
  </picture>
</p>

<h1 align="center">L'API derrière chaque réservation.</h1>

<p align="center">Catalogue automobile, authentification JWT et gestion des locations avec Laravel.</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.2 ou supérieur">
  <img src="https://img.shields.io/badge/Laravel-11-FF2D20?logo=laravel&logoColor=white" alt="Laravel 11">
  <img src="https://img.shields.io/badge/MySQL-4479A1?logo=mysql&logoColor=white" alt="MySQL">
  <img src="https://img.shields.io/badge/JWT-18181B?logo=jsonwebtokens&logoColor=white" alt="JWT">
  <img src="https://img.shields.io/badge/Composer-2-885630?logo=composer&logoColor=white" alt="Composer 2">
</p>

<p align="center">
  <a href="#aperçu-du-produit">Aperçu</a> · <a href="#installation-locale">Installation</a> · <a href="#api">API</a> · <a href="#tests">Tests</a> · <a href="https://github.com/saadshr/carrental-frontend">Frontend React</a>
</p>

## Aperçu du produit

![Accueil du frontend SaadRent connecté à l'API Laravel](docs/assets/home-desktop-1920.jpg)

**Capture réelle du frontend — navigateur 1920 × 1080.** L'interface est maintenue dans [carrental-frontend](https://github.com/saadshr/carrental-frontend). Cette capture présente le produit connecté à l'API locale, avec des véhicules de démonstration et les illustrations utilisées par l'application. Ce dépôt contient le serveur Laravel.

## Responsabilités du serveur

- **Catalogue** : consultation publique, recherche et filtres ; création, modification et suppression réservées aux administrateurs.
- **Authentification** : inscription, connexion, profil et déconnexion avec JWT.
- **Réservations** : contrôle des dates et du véhicule, calcul du montant côté serveur, consultation et annulation selon les permissions.
- **Administration** : liste des réservations, confirmation et statistiques pour le tableau de bord.
- **Cohérence des données** : relations Eloquent, validation et transactions avec verrouillage lors des opérations de réservation.

Les dépôts frontend et backend ont leurs propres dépendances, configurations et historiques Git. La communication utilise une API REST JSON sous `/api`.

## Installation locale

Prérequis : **PHP 8.2+** avec les extensions requises par Laravel et `pdo_mysql`, **Composer 2**, et **MySQL**. Préparer une base vide dédiée et un compte autorisé à y appliquer les migrations.

```powershell
git clone https://github.com/saadshr/carrental-backend.git
Set-Location carrental-backend
composer install

# Conserver une configuration locale existante
if (!(Test-Path .env)) { Copy-Item .env.example .env }
```

Renseigner dans `.env` les paramètres `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` et `DB_PASSWORD`. Le fichier [.env.example](.env.example) documente la configuration sans inclure de secrets. Pour une nouvelle installation :

```powershell
php artisan key:generate
php artisan jwt:secret
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8000
```

Ne pas régénérer les clés d'une installation déjà utilisée. Avant toute migration sur une base existante, examiner les migrations et sauvegarder les données ; ne pas utiliser `migrate:fresh` sur une base à préserver.

Vérifier [l'état du serveur](http://127.0.0.1:8000/up) et [le catalogue JSON](http://127.0.0.1:8000/api/cars). Configurer le frontend avec `REACT_APP_API_URL=http://127.0.0.1:8000/api`. Les origines autorisées sont définies dans [config/cors.php](config/cors.php) et doivent être adaptées à l'hébergement choisi.

### Données de démonstration

Sur une **base locale jetable uniquement**, `php artisan db:seed --class=CarSeeder` charge ou met à jour les véhicules de démonstration. Ne pas exécuter ce seeder sur une base existante à préserver.

La création du compte de démonstration `admin@carrental.com` est limitée aux environnements `local` et `testing` et exige une valeur locale `SAADRENT_DEMO_PASSWORD` d'au moins 12 caractères. Aucun mot de passe n'est fourni dans le dépôt ; un compte existant n'est pas réinitialisé.

## API

Toutes les routes suivantes sont préfixées par **`/api`**. Envoyer `Accept: application/json` et, pour les requêtes JSON, `Content-Type: application/json`. Les routes protégées attendent `Authorization: Bearer <token>`, obtenu à l'inscription ou à la connexion.

### Accès public

- `POST /register` · inscription.
- `POST /login` · connexion.
- `GET /cars` · catalogue.
- `GET /cars/{id}` · détail d'un véhicule.

Le catalogue accepte `search`, `type`, `status` et `max_price`. Les catégories sont `economy`, `standard`, `luxury` et `suv` ; les statuts sont `available`, `rented` et `maintenance`.

```http
GET /api/cars?type=suv&status=available&max_price=900
Accept: application/json
```

### Utilisateur authentifié

- `GET /me` et `POST /logout` · session.
- `GET /dashboard` · statistiques personnelles.
- `GET /reservations` et `POST /reservations` · historique et création.
- `PUT /reservations/{id}/cancel` · annulation autorisée.

La création attend `car_id`, `start_date`, `end_date` et éventuellement `notes`. La date de début ne peut pas être passée et la date de fin doit être postérieure. Le serveur détermine l'utilisateur et le montant à partir du véhicule et de la durée ; le montant fourni par le navigateur ne fait pas autorité.

### Administrateur

- `POST /cars`, `PUT /cars/{id}`, `DELETE /cars/{id}` · gestion du parc.
- `GET /admin/reservations` · suivi global.
- `PUT /admin/reservations/{id}/confirm` · confirmation d'une réservation en attente.
- `GET /admin/dashboard` · indicateurs du parc et des réservations.

Les contrats effectifs sont définis dans [routes/api.php](routes/api.php) et [app/Http/Controllers](app/Http/Controllers). Les tests API documentent aussi les cas de validation, d'authentification et de refus d'accès.

## Architecture et données

- [app/Models](app/Models) : `User`, `Car`, `Reservation` et leurs relations Eloquent.
- [app/Http/Controllers](app/Http/Controllers) : actions API et validation.
- [app/Http/Middleware](app/Http/Middleware) : contrôle du rôle administrateur.
- [database/migrations](database/migrations) : schéma versionné.
- [config/cors.php](config/cors.php) : accès du navigateur à l'API.
- [tests](tests) : tests automatisés et préparation du navigateur.

Un utilisateur et un véhicule possèdent chacun plusieurs réservations. Chaque réservation appartient à un utilisateur et à un véhicule. Les opérations de réservation utilisent des transactions et des verrous pour protéger la cohérence des changements de statut.

## Tests

```powershell
php vendor/bin/phpunit
```

Le bootstrap de test force **SQLite en mémoire**, avant les migrations, sans utiliser la base MySQL locale. La suite couvre notamment JWT, permissions, validation, calcul du prix, transitions des réservations et CORS. PHP doit disposer de `pdo_sqlite`.

Pour les parcours complets, exécuter `npm run test:e2e` depuis le [frontend](https://github.com/saadshr/carrental-frontend). Son lanceur utilise [tests/prepare-browser.php](tests/prepare-browser.php), crée une base SQLite temporaire et des identifiants éphémères, puis démarre ses propres serveurs sur les ports **3011 / 8011** et nettoie ses ressources. Il refuse de réutiliser une application existante.

### Limites de vérification

**La validation MySQL reste à effectuer sur une instance authentifiée.** Les tests SQLite ne prouvent pas le comportement des verrous ni la compatibilité opérationnelle d'une installation MySQL particulière. Aucune remise à zéro d'une base existante n'est nécessaire pour exécuter la suite automatisée.

La disponibilité représente le statut actuel du véhicule, sans calendrier par période. Le modèle expose une image par véhicule. Le paiement en ligne et la modification du profil ne font pas partie du périmètre actuel.

---

Développé par **Saad Sahraoui** · [GitHub](https://github.com/saadshr) · [Dépôt frontend](https://github.com/saadshr/carrental-frontend)
