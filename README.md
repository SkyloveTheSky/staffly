# Gestion RH

Application de gestion des ressources humaines et de la paie, destinée aux entreprises malgaches. Elle sépare l’espace administrateur et l’espace employé. L’inscription publique est désactivée : seuls les administrateurs créent les comptes.

## Pile technique

- PHP 8.3 et Laravel 13
- Inertia.js et React 18
- Vite et Tailwind CSS
- SQLite ou MySQL
- PDF des bulletins via DomPDF

## Fonctionnalités

### Administration

- Tableau de bord (effectifs, paie, graphiques)
- Agenda et rappels d’événements du jour
- Employés : création, modification, suppression
- Paie : génération, suivi de paiement, bulletin PDF (CNAPS, IRSA, heures supplémentaires, congés)
- Présences : pointage avec zone géographique autour du site
- Congés : congé payé, congé non payé, repos maladie, validation
- Charges patronales
- Heures supplémentaires configurables par poste
- Messagerie interne et notifications
- Gestionnaire de fichiers
- Fiche entreprise : identité, journée de travail, pointage, localisation, cotisations
- Paramètres de compte et d’affichage

### Employés

- Tableau de bord personnel
- Bulletins de paie
- Pointage du jour
- Demande de congé
- Messages et fichiers (envoi vers l’administration, sans création de dossier)

### Langue

L’interface est disponible en français et en anglais. Le français est la langue par défaut. Les documents PDF et les notifications métier restent en français. Les données (noms, montants, notes, fichiers) ne sont pas traduites.

## Prérequis

- PHP 8.3 ou supérieur
- Composer
- PDO avec `pdo_sqlite` ou `pdo_mysql`
- Extensions PHP : `ctype`, `fileinfo`, `mbstring`, `openssl`, `tokenizer`, `xml` et `dom`
- SQLite ou MySQL/MariaDB
- Node.js 20.19+ ou 22.12+ uniquement pour compiler les assets depuis les sources

## Installation sur un serveur

1. Télécharger le projet sur le serveur et installer les dépendances PHP. Pour un déploiement depuis les sources :

```
git clone https://github.com/SkyloveTheSky/management_laravel.git
cd management_laravel
composer install --no-dev --optimize-autoloader
```

Si les assets compilés ne sont pas fournis, les générer avant le déploiement :

```
npm ci
npm run build
```

Node.js n’est pas nécessaire pour faire fonctionner l’application après cette étape.

2. Configurer le serveur web pour que la racine du site pointe vers le dossier `public/` du projet, et non vers sa racine. Le processus PHP doit pouvoir écrire dans `storage/`, `bootstrap/cache/` et créer le fichier `.env` à la racine du projet. Utiliser HTTPS en production.

3. Ouvrir le site dans un navigateur. Au premier accès, l’application crée un `.env` avec une clé unique et des paramètres de démarrage sûrs, puis redirige vers `/install`.

4. Dans l’assistant, choisir SQLite ou une base MySQL/MariaDB vide, puis renseigner l’entreprise et le premier compte administrateur. L’assistant vérifie les prérequis, exécute les migrations et verrouille l’installation. Il ne lance pas les seeders de démonstration.

L’installation ne doit pas être faite dans une base déjà utilisée. Après l’installation, les routes `/install` ne sont plus accessibles. Conserver `.env` hors de la racine web et ne pas le publier.

### Exemple Apache

Dans le VirtualHost, le `DocumentRoot` doit viser `public/` :

```apache
DocumentRoot /var/www/management/public
<Directory /var/www/management/public>
    AllowOverride All
    Require all granted
</Directory>
```

### Développement local

Pour travailler sur le code, installer aussi les dépendances de développement :

```
composer install
npm ci
npm run dev
```

Le serveur PHP peut être lancé avec `php artisan serve`. La première visite ouvre le même assistant `/install`. Les seeders sont réservés aux environnements `local` et `testing` ; ne pas exécuter `php artisan db:seed` en production.

Après l’installation, connexion administrateur : `/admin/login`. Connexion employé : `/login`.

## Planification

La commande `agenda:remind` notifie les administrateurs des événements du jour. En production, configurer le cron Laravel :

```
* * * * * cd /var/www/management && php artisan schedule:run >> /dev/null 2>&1
```

En local, lancer `php artisan schedule:work` ou exécuter la commande à la main.

## Tests

```
php artisan test
```

Les suites couvrent notamment le pointage, les congés, les rappels d’agenda et le changement de langue.

## Structure utile

```
app/Http/Controllers/Admin    Contrôleurs de l’espace administrateur
app/Http/Controllers/User     Contrôleurs de l’espace employé
app/Services                  Paie, congés, présences, messagerie, agenda
resources/js/Pages            Pages Inertia (React)
resources/js/i18n             Dictionnaires français et anglais
lang                          Messages serveur (validation, flash)
database/migrations           Schéma
tests/Feature                 Tests fonctionnels
```

## Licence

Usage interne. Les composants Laravel utilisés restent sous licence MIT.
