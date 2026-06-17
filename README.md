# WiFi Guardian

Controle parental WiFi pour Freebox (Delta, Ultra, Pop). Dashboard web + bridge local qui pilote l'API Freebox pour bloquer/debloquer les appareils enfants selon un couvre-feu configurable.

## Fonctionnalites

- **Couvre-feu automatique** : regles horaires par jour de la semaine (ex: 21h-07h)
- **Blocage/deblocage instantane** depuis le dashboard
- **Exceptions temporaires** : debloquer un appareil pour 30min, 1h, etc.
- **Detection automatique** des appareils via l'API Freebox
- **Profils** : parent, enfant, autre, ignore
- **Historique** complet des actions (blocages, deblocages, syncs)
- **Interface dark mode** responsive (mobile + desktop)

## Architecture

```
┌─────────────────┐     HTTPS      ┌─────────────────┐
│   Navigateur    │ ◄────────────► │    Dashboard     │
│   (vous)        │                │  (PHP + MySQL)   │
└─────────────────┘                └────────┬─────────┘
                                            │ Sync API
                                            │ (Bearer token)
┌─────────────────┐    HTTP/local  ┌────────▼─────────┐
│    Freebox      │ ◄────────────► │     Bridge       │
│    (routeur)    │   API v4       │  (Python, local) │
└─────────────────┘                └──────────────────┘
```

- Le **Dashboard** heberge l'interface web et la base de donnees (regles, appareils, logs)
- Le **Bridge** tourne sur une machine locale (meme reseau que la Freebox) et synchronise les etats entre le dashboard et la Freebox toutes les 15 secondes

## Prerequis

- **Freebox** Delta, Ultra ou Pop (API v4+ avec `network_control`)
- **Serveur web** : PHP 7.4+ avec PDO MySQL
- **Base de donnees** : MySQL 5.7+ ou MariaDB 10.3+
- **Machine locale** : Python 3.6+ (pour le bridge), sur le meme reseau que la Freebox

## Installation

### 1. Dashboard

Uploadez le contenu du dossier `dashboard/` sur votre serveur web.

Creez le fichier de secrets **en dehors du webroot** (ex: `/private/.wifiguardian_secrets.php`) :

```php
<?php
define('WG_DB_HOST', '127.0.0.1');
define('WG_DB_NAME', 'wifiguardian');
define('WG_DB_USER', 'wg_user');
define('WG_DB_PASS', 'votre_mot_de_passe');

define('WG_ADMIN_USER', 'admin');
define('WG_ADMIN_PASS_HASH', password_hash('votre_mot_de_passe', PASSWORD_DEFAULT));

define('WG_SYNC_TOKEN', 'un_token_aleatoire_long');
```

Adaptez le chemin dans `dashboard/config.php` (ligne 6) si necessaire :

```php
$secrets_path = dirname(dirname(__DIR__)) . '/private/.wifiguardian_secrets.php';
```

Creez la base de donnees et lancez la migration :

```bash
mysql -u root -e "CREATE DATABASE wifiguardian CHARACTER SET utf8mb4;"
curl https://votre-serveur/wifiguardian/migrate.php
```

### 2. Bridge

Sur votre machine locale (meme reseau WiFi que la Freebox) :

```bash
# Copiez le fichier de config
cp bridge/config.example.json ~/.wifiguardian_bridge.json

# Editez avec vos valeurs
nano ~/.wifiguardian_bridge.json
```

Remplissez :
- `dashboard_url` : l'URL de votre dashboard
- `sync_token` : le meme token que `WG_SYNC_TOKEN` dans les secrets PHP
- `freebox_app_token` : obtenu via l'enregistrement Freebox (voir ci-dessous)
- `freebox_app_id` : identifiant unique de votre app

#### Enregistrement Freebox

Lors du premier lancement, vous devez enregistrer l'application aupres de votre Freebox. Utilisez l'API d'autorisation :

```bash
curl -X POST http://mafreebox.freebox.fr/api/v4/login/authorize/ \
  -H "Content-Type: application/json" \
  -d '{"app_id":"fr.example.wifiguardian","app_name":"WiFi Guardian","app_version":"1.0","device_name":"Mon PC"}'
```

Validez sur l'ecran LCD de la Freebox, puis recuperez le `app_token` retourne.

#### Lancement

```bash
python3 bridge/bridge.py
```

Le bridge poll le dashboard toutes les 15 secondes et applique les changements sur la Freebox.

### 3. Profil Freebox

Creez un profil de controle parental dans l'interface Freebox (Freebox OS > Controle parental) et notez son `profile_id` (visible dans l'URL ou via l'API). Mettez-le dans la config du bridge.

## Configuration

### Regles de couvre-feu

Depuis le dashboard, onglet **Regles** :
- Ajoutez des plages horaires de blocage (ex: 21:00 → 07:00)
- Par jour ou tous les jours
- Activez/desactivez individuellement

### Profils d'appareils

- **parent** : jamais bloque automatiquement
- **enfant** : soumis aux regles de couvre-feu
- **autre** : pas de blocage automatique
- **ignore** : masque de l'interface

### Exceptions

Debloquez temporairement un appareil enfant (ex: pour les devoirs) sans modifier les regles globales.

## Endpoints API

| Endpoint | Actions |
|---|---|
| `api/sync.php` | `status`, `get_rules`, `update_devices`, `report_status`, `update_online` |
| `api/devices.php` | `list`, `get`, `set_profile`, `rename`, `set_type`, `bulk_ignore` |
| `api/rules.php` | `list`, `create`, `update`, `toggle`, `delete` |
| `api/override.php` | `list`, `create`, `quick_block`, `delete` |
| `api/logs.php` | Filtres: `device_id`, `action`, `date_from`, `date_to` |

## Licence

MIT — voir [LICENSE](LICENSE).
