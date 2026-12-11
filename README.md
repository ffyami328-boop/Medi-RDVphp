# MediRDV (PHP / MySQL) – Application de prise de rendez-vous médical

Application web : le patient recherche un médecin, filtre par spécialité, réserve un créneau, consulte son historique, son dossier médical et ses factures. Le docteur (administrateur) gère son agenda, les dossiers de ses patients et la facturation.

**Stack** : PHP 7.4+ (PDO), MySQL 5.7+ / MariaDB 10.2+, HTML/CSS/JavaScript natif, icônes SVG intégrées (aucun emoji, aucune dépendance externe).

## Comptes créés par l'installation
| Profil | E-mail | Mot de passe |
|---|---|---|
| Patient (utilisateur) | patient@medirdv.mg | Patient@2026 |
| Docteur (administrateur) | docteur@medirdv.mg | Docteur@2026 |

Changez ces mots de passe si vous publiez le site.

## Installation avec XAMPP (Windows)
1. Copiez le dossier dans `C:\xampp\htdocs\medirdv`.
2. Dans XAMPP, démarrez **Apache** et **MySQL**.
3. Ouvrez http://localhost/medirdv/install.php : crée la base `medirdv`, les tables et les 2 comptes (une seule fois).
4. Ouvrez http://localhost/medirdv/ et connectez-vous.

Réglages (hôte, utilisateur, mot de passe MySQL, fuseau horaire) : `config.php`. Sans XAMPP : `php -S localhost:8000` dans le dossier, avec MySQL démarré.
Import manuel possible : créez la base `medirdv` dans phpMyAdmin puis importez `schema.sql`.

## Fonctionnalités (cahier des charges)
Recherche de médecin · filtre par spécialité et ville · réservation de créneau (double réservation impossible) · historique des rendez-vous (annulation patient jusqu'à 2 h avant) · dossiers médicaux (le docteur n'accède qu'aux patients avec qui il a un rendez-vous) · facturation (facture par consultation terminée, suivi du paiement, impression / PDF).

## Structure
```
index.html   interface (SPA responsive)    api.php      API REST (PDO + sessions)
config.php   réglages                      schema.sql   structure MySQL
install.php  installation (1 fois)         .htaccess    bloque l'accès à schema.sql
```
Tables : `users`, `slots`, `rdv`, `dossiers`, `factures`.

## Sécurité
Mots de passe hachés (`password_hash`) · requêtes préparées PDO · session HttpOnly + SameSite=Strict · en-tête anti-CSRF sur les écritures · contrôle des rôles côté serveur · échappement HTML côté client. Après installation, supprimez `install.php`.

## Limites
Pas de paiement en ligne réel, de SMS / e-mails ni de pièces jointes. N'importe qui peut s'inscrire comme « Médecin » depuis le formulaire (à restreindre avant une mise en ligne).
