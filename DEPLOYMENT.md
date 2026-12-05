# Déploiement & sécurité — GAAM

## 1. Prérequis

- PHP **8.1 ou plus** (extensions `pdo_mysql` et `fileinfo`)
- MySQL 5.7+ / MariaDB 10.4+
- Apache avec `mod_rewrite`/`mod_headers` et **`AllowOverride All`**, pour que les fichiers `.htaccess` soient pris en compte.
  La plupart des hébergeurs mutualisés (InfinityFree, Hostinger, o2switch…) sont déjà configurés ainsi.

## 2. Installation

1. Envoyer les fichiers du projet sur le serveur (sans `.git`, ni `.env` local).
2. Créer une base de données et un **utilisateur MySQL dédié** (pas `root`), avec seulement les droits
   `SELECT, INSERT, UPDATE, DELETE` sur cette base.
3. Importer `database/ecommerce.sql`.
4. Copier `.env.example` en `.env` et le remplir :
   ```ini
   DB_HOST = localhost
   DB_PORT = 3306
   DB_NAME = nom_de_la_base
   DB_USER = utilisateur_dedie
   DB_PASSWORD = mot_de_passe_fort
   BASE_URL = /          ; "/" si le site est à la racine du domaine
   APP_DEBUG = false     ; ne jamais mettre true en production
   ```
5. Si `BASE_URL` n'est pas `/e-commerce-multi-role/`, adapter la ligne `ErrorDocument 404` dans `.htaccess`
   (ex. `ErrorDocument 404 /404.php`).
6. Vérifier que PHP peut écrire dans `assets/images/products/`, `assets/images/users/admin/` et `assets/images/users/vendor/`.
7. Activer **HTTPS** (Let's Encrypt, souvent gratuit chez l'hébergeur). Le cookie de session passe automatiquement en `Secure`.

## 3. ⚠️ Avant de rendre le site public

Les comptes de démonstration du dump SQL ont des mots de passe connus (`admin123`, `seller123`, `customer123`),
et ils sont écrits dans le README. **Changez au minimum le mot de passe admin** :

```bash
php -r 'echo password_hash("UN-MOT-DE-PASSE-FORT", PASSWORD_DEFAULT), PHP_EOL;'
```
```sql
UPDATE users SET password = '<hash affiché>' WHERE email = 'admin@gaam.com';
```

Pour un entretien, vous pouvez garder un compte client et un compte vendeur de démo, et ne donner l'accès admin
qu'à la personne qui vous évalue.

### Vérifications rapides après déploiement

Ces URL doivent répondre **403 ou 404**, jamais afficher de contenu :

- `https://votre-site/.env`
- `https://votre-site/database/ecommerce.sql`
- `https://votre-site/includes/db.php`

`https://votre-site/pages/admin/users.php` sans être connecté doit rediriger vers la page de connexion.

## 4. Mesures de sécurité en place

| Risque | Protection | Où |
|---|---|---|
| Accès aux pages / actions sans droits | `require_role()` sur chaque page, `require_role_json()` sur chaque endpoint `fetch()` | `includes/security.php` |
| Un vendeur modifie les données d'un autre (IDOR) | Toutes les requêtes produit/commande filtrent sur `id_seller` du vendeur connecté | `includes/functions.php` |
| CSRF | Jeton aléatoire par session, vérifié avec `hash_equals` sur tous les POST (champ caché ou en-tête `X-CSRF-Token`). Cookie `SameSite=Lax` | `csrf_field()`, `verify_csrf()` |
| Injection SQL | Requêtes préparées partout, vraies requêtes préparées (`ATTR_EMULATE_PREPARES = false`), tri du catalogue par liste blanche | `includes/db.php` |
| XSS | `e()` (`htmlspecialchars` + `ENT_QUOTES`) sur toutes les sorties, `escapeHtml()` dans le JS du panier, `json_encode(... JSON_HEX_TAG ...)` dans les `<script>` | pages, `cart.js`, `shipping.js` |
| Upload d'un script (`.php`) | Type réel vérifié (`finfo` + `getimagesize`), extension et nom choisis par le serveur, 3 Mo max, PHP désactivé dans `assets/images/` | `handle_image_upload()`, `assets/images/.htaccess` |
| Mots de passe | `password_hash` / `password_verify` uniquement (plus de comparaison en clair), 8 caractères min. | `login.php`, `auth-signup.php` |
| Force brute | Blocage 15 min après 5 échecs de connexion par IP | `login_record_failure()` |
| Vol / fixation de session | `session_regenerate_id()` à la connexion, cookie `HttpOnly`, `Secure` en HTTPS, `use_strict_mode` | `start_secure_session()` |
| Manipulation du panier (prix, quantités) | Le serveur ne garde que (id, quantité) ; existence, stock et quantités vérifiés en base, stock décrémenté dans une transaction (`SELECT … FOR UPDATE`) | `pages/public/history.php` |
| Fuite d'informations | Erreurs PHP/SQL masquées en production (journalisées), `.env` / `.sql` / `includes/` / `.git` bloqués | `config.php`, `.htaccess` |
| Clickjacking, sniffing | `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, CSP `frame-ancestors` | `send_security_headers()` |

## 5. Pistes d'amélioration (non bloquantes)

- Enregistrer le **prix unitaire au moment de la commande** dans `orders_items` : aujourd'hui le chiffre d'affaires
  est recalculé avec le prix actuel du produit.
- Remplacer le panier `localStorage` par les tables `cart` / `cart_items` déjà présentes dans la base.
- Ajouter une Content-Security-Policy complète (il faudrait sortir les scripts inline dans des fichiers `.js`).
- Réinitialisation du mot de passe par email (le lien « Forget Password? » est vide).
