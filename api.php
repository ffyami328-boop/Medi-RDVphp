<?php
ini_set('display_errors', '0');
require __DIR__ . '/config.php';
date_default_timezone_set(TIMEZONE);
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict']);
session_start();
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function out($d) { echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function fail(int $c, string $m) { http_response_code($c); out(['error' => $m]); }
try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
} catch (PDOException $e) { fail(500, 'Connexion MySQL impossible : démarrez MySQL, vérifiez config.php et lancez install.php'); }

function rows(string $sql, array $a = []): array { global $pdo; $s = $pdo->prepare($sql); $s->execute($a); return $s->fetchAll(); }
function one(string $sql, array $a = []) { return rows($sql, $a)[0] ?? null; }
function run(string $sql, array $a = []): int { global $pdo; $s = $pdo->prepare($sql); $s->execute($a); return $s->rowCount(); }
function field(array $b, string $k, int $n = 200, bool $req = true): string {
    $v = isset($b[$k]) && is_scalar($b[$k]) ? trim((string)$b[$k]) : '';
    if ($req && $v === '') fail(400, "Champ requis : $k");
    if (mb_strlen($v) > $n) fail(400, "Champ trop long : $k");
    return $v;
}
function pdt($v): DateTime {
    $d = is_string($v) ? DateTime::createFromFormat('Y-m-d\TH:i', $v) : false;
    if (!$d || $d->format('Y-m-d\TH:i') !== $v) fail(400, 'Date/heure invalide (format AAAA-MM-JJTHH:MM)');
    return $d;
}
function need(?string $role = null) {
    global $u;
    if (!$u) fail(401, 'Connexion requise');
    if ($role && $u['role'] !== $role) fail(403, 'Action non autorisée pour votre profil');
}
function pub(array $r): array { return array_intersect_key($r, array_flip(['id', 'email', 'role', 'nom', 'specialite', 'ville', 'adresse', 'tarif', 'tel'])); }
function hasLink(int $med, int $pat) { return one("SELECT 1 FROM rdv WHERE medecin_id=? AND patient_id=? AND statut<>'annule'", [$med, $pat]); }
function startSession(int $id) { session_regenerate_id(true); $_SESSION['uid'] = $id; }

$m = $_SERVER['REQUEST_METHOD'];
$p = '/' . trim((string)($_GET['r'] ?? ''), '/');
if ($m !== 'GET' && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') fail(403, 'Requête refusée');
$b = [];
if ($m === 'POST') {
    $raw = file_get_contents('php://input');
    if (strlen($raw) > 100000) fail(413, 'Requête trop volumineuse');
    $b = $raw === '' ? [] : json_decode($raw, true);
    if (!is_array($b)) fail(400, 'Corps JSON invalide');
}
$u = !empty($_SESSION['uid']) ? one('SELECT * FROM users WHERE id=?', [$_SESSION['uid']]) : null;
$now = date('Y-m-d\TH:i');

try {
    if ($m === 'POST' && $p === '/register') {
        $role = $b['role'] ?? '';
        if (!in_array($role, ['patient', 'medecin'], true)) fail(400, 'Profil invalide');
        $email = strtolower(field($b, 'email', 120));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail(400, 'Adresse e-mail invalide');
        $pwd = is_string($b['password'] ?? null) ? $b['password'] : '';
        if (strlen($pwd) < 8) fail(400, 'Mot de passe : 8 caractères minimum');
        $nom = field($b, 'nom', 100); $tel = field($b, 'tel', 30, false) ?: null;
        $spec = $ville = $adr = $tarif = null;
        if ($role === 'medecin') {
            $spec = field($b, 'specialite', 80); $ville = field($b, 'ville', 80); $adr = field($b, 'adresse', 200, false) ?: null;
            if (!is_numeric($b['tarif'] ?? null) || $b['tarif'] < 0 || $b['tarif'] > 10000000) fail(400, 'Tarif invalide');
            $tarif = (float)$b['tarif'];
        }
        try {
            run('INSERT INTO users(email,pwd,role,nom,specialite,ville,adresse,tarif,tel) VALUES(?,?,?,?,?,?,?,?,?)',
                [$email, password_hash($pwd, PASSWORD_DEFAULT), $role, $nom, $spec, $ville, $adr, $tarif, $tel]);
        } catch (PDOException $e) { if ((string)$e->getCode() === '23000') fail(409, 'Cette adresse e-mail est déjà utilisée'); throw $e; }
        $id = (int)$pdo->lastInsertId(); startSession($id);
        out(pub(one('SELECT * FROM users WHERE id=?', [$id])));
    }
    if ($m === 'POST' && $p === '/login') {
        $r = one('SELECT * FROM users WHERE email=?', [strtolower(field($b, 'email', 120))]);
        if (!$r || !password_verify(is_string($b['password'] ?? null) ? $b['password'] : '', $r['pwd'])) fail(401, 'E-mail ou mot de passe incorrect');
        startSession((int)$r['id']); out(pub($r));
    }
    if ($m === 'POST' && $p === '/logout') { $_SESSION = []; session_destroy(); out(['ok' => true]); }
    if ($m === 'GET' && $p === '/me') { need(); out(pub($u)); }
    if ($m === 'GET' && $p === '/specialites')
        out(array_column(rows("SELECT DISTINCT specialite FROM users WHERE role='medecin' ORDER BY specialite"), 'specialite'));
    if ($m === 'GET' && $p === '/medecins') {
        $sql = "SELECT id,nom,specialite,ville,adresse,tarif,tel FROM users WHERE role='medecin'"; $a = [];
        if (!empty($_GET['q']) && is_string($_GET['q'])) { $sql .= ' AND (nom LIKE ? OR specialite LIKE ? OR ville LIKE ?)'; $l = '%' . $_GET['q'] . '%'; array_push($a, $l, $l, $l); }
        if (!empty($_GET['specialite']) && is_string($_GET['specialite'])) { $sql .= ' AND specialite=?'; $a[] = $_GET['specialite']; }
        if (!empty($_GET['ville']) && is_string($_GET['ville'])) { $sql .= ' AND ville LIKE ?'; $a[] = '%' . $_GET['ville'] . '%'; }
        out(rows($sql . ' ORDER BY nom', $a));
    }
    if ($m === 'GET' && preg_match('#^/medecins/(\d+)/slots$#', $p, $mt))
        out(rows("SELECT s.id, s.debut FROM slots s WHERE s.medecin_id=? AND s.debut>? AND NOT EXISTS(
            SELECT 1 FROM rdv r WHERE r.medecin_id=s.medecin_id AND r.debut=s.debut AND r.statut<>'annule') ORDER BY s.debut", [(int)$mt[1], $now]));
    if ($m === 'POST' && $p === '/slots') {
        need('medecin'); $ds = $b['debuts'] ?? null;
        if (!is_array($ds) || !$ds || count($ds) > 100) fail(400, 'Fournissez entre 1 et 100 créneaux');
        $n = 0;
        foreach ($ds as $d) {
            if (pdt($d)->format('Y-m-d\TH:i') <= $now) fail(400, 'Un créneau doit être dans le futur');
            $n += run('INSERT IGNORE INTO slots(medecin_id,debut) VALUES(?,?)', [$u['id'], $d]);
        }
        out(['ajoutes' => $n]);
    }
    if ($m === 'DELETE' && preg_match('#^/slots/(\d+)$#', $p, $mt)) {
        need('medecin'); $s = one('SELECT * FROM slots WHERE id=? AND medecin_id=?', [(int)$mt[1], $u['id']]);
        if (!$s) fail(404, 'Créneau introuvable');
        if (one("SELECT 1 FROM rdv WHERE medecin_id=? AND debut=? AND statut<>'annule'", [$u['id'], $s['debut']])) fail(409, 'Ce créneau est réservé : annulez d\'abord le rendez-vous');
        run('DELETE FROM slots WHERE id=?', [$s['id']]); out(['ok' => true]);
    }
    if ($m === 'POST' && $p === '/rdv') {
        need('patient'); $mid = (int)($b['medecin_id'] ?? 0); $d = field($b, 'debut', 20); $motif = field($b, 'motif', 300);
        if (pdt($d)->format('Y-m-d\TH:i') <= $now) fail(400, 'Ce créneau est passé');
        if (!one('SELECT 1 FROM slots WHERE medecin_id=? AND debut=?', [$mid, $d])) fail(404, 'Créneau inexistant');
        try { run('INSERT INTO rdv(medecin_id,patient_id,debut,motif) VALUES(?,?,?,?)', [$mid, $u['id'], $d, $motif]); }
        catch (PDOException $e) { if ((string)$e->getCode() === '23000') fail(409, 'Ce créneau vient d\'être réservé par quelqu\'un d\'autre'); throw $e; }
        out(['id' => (int)$pdo->lastInsertId()]);
    }
    if ($m === 'GET' && $p === '/rdv') {
        need();
        out(rows("SELECT r.id,r.debut,r.motif,r.statut,r.patient_id,r.medecin_id,m.nom medecin_nom,m.specialite,p.nom patient_nom,f.id facture_id,f.statut facture_statut
            FROM rdv r JOIN users m ON m.id=r.medecin_id JOIN users p ON p.id=r.patient_id LEFT JOIN factures f ON f.rdv_id=r.id
            WHERE r.{$u['role']}_id=? ORDER BY r.debut DESC", [$u['id']]));
    }
    if ($m === 'POST' && preg_match('#^/rdv/(\d+)/(annuler|terminer)$#', $p, $mt)) {
        need(); $r = one("SELECT * FROM rdv WHERE id=? AND {$u['role']}_id=?", [(int)$mt[1], $u['id']]);
        if (!$r) fail(404, 'Rendez-vous introuvable');
        if ($r['statut'] !== 'confirme') fail(409, 'Ce rendez-vous n\'est plus modifiable');
        $start = pdt($r['debut'])->getTimestamp();
        if ($mt[2] === 'annuler') {
            if ($u['role'] === 'patient' && $start - time() < ANNULATION_HEURES * 3600) fail(409, 'Annulation impossible moins de ' . ANNULATION_HEURES . ' h avant le rendez-vous');
            $new = 'annule';
        } else {
            need('medecin');
            if ($start > time()) fail(409, 'Le rendez-vous n\'a pas encore eu lieu');
            $new = 'termine';
        }
        run('UPDATE rdv SET statut=? WHERE id=?', [$new, $r['id']]); out(['statut' => $new]);
    }
    if ($m === 'GET' && $p === '/patients') {
        need('medecin');
        out(rows("SELECT DISTINCT p.id,p.nom,p.tel,p.email FROM rdv r JOIN users p ON p.id=r.patient_id WHERE r.medecin_id=? AND r.statut<>'annule' ORDER BY p.nom", [$u['id']]));
    }
    if ($p === '/dossiers' && in_array($m, ['GET', 'POST'], true)) {
        need();
        $pid = $u['role'] === 'patient' ? $u['id'] : ($b['patient_id'] ?? $_GET['patient_id'] ?? null);
        if (!is_numeric($pid)) fail(400, 'Patient requis');
        $pid = (int)$pid;
        if ($u['role'] === 'medecin' && !hasLink($u['id'], $pid)) fail(403, 'Accès refusé : aucun rendez-vous avec ce patient');
        if ($m === 'GET')
            out(rows('SELECT d.id,d.titre,d.contenu,d.cree,a.nom auteur,a.role auteur_role FROM dossiers d JOIN users a ON a.id=d.auteur_id WHERE d.patient_id=? ORDER BY d.id DESC', [$pid]));
        run('INSERT INTO dossiers(patient_id,auteur_id,titre,contenu,cree) VALUES(?,?,?,?,?)', [$pid, $u['id'], field($b, 'titre', 120), field($b, 'contenu', 5000), $now]);
        out(['id' => (int)$pdo->lastInsertId()]);
    }
    if ($m === 'GET' && $p === '/factures') {
        need();
        out(rows("SELECT f.id,f.montant,f.statut,f.cree,r.debut,r.motif,m.nom medecin_nom,p.nom patient_nom FROM factures f
            JOIN rdv r ON r.id=f.rdv_id JOIN users m ON m.id=r.medecin_id JOIN users p ON p.id=r.patient_id
            WHERE r.{$u['role']}_id=? ORDER BY f.id DESC", [$u['id']]));
    }
    if ($m === 'POST' && $p === '/factures') {
        need('medecin'); $r = one('SELECT * FROM rdv WHERE id=? AND medecin_id=?', [(int)($b['rdv_id'] ?? 0), $u['id']]);
        if (!$r) fail(404, 'Rendez-vous introuvable');
        if ($r['statut'] !== 'termine') fail(409, 'Terminez la consultation avant de facturer');
        $raw = trim((string)($b['montant'] ?? ''));
        $mont = $raw === '' ? (float)$u['tarif'] : (is_numeric($raw) ? (float)$raw : -1);
        if ($mont < 0 || $mont > 10000000) fail(400, 'Montant invalide');
        try { run('INSERT INTO factures(rdv_id,montant,cree) VALUES(?,?,?)', [$r['id'], $mont, $now]); }
        catch (PDOException $e) { if ((string)$e->getCode() === '23000') fail(409, 'Une facture existe déjà pour ce rendez-vous'); throw $e; }
        out(['id' => (int)$pdo->lastInsertId()]);
    }
    if ($m === 'POST' && preg_match('#^/factures/(\d+)/payer$#', $p, $mt)) {
        need('medecin');
        if (!one('SELECT 1 FROM factures f JOIN rdv r ON r.id=f.rdv_id WHERE f.id=? AND r.medecin_id=?', [(int)$mt[1], $u['id']])) fail(404, 'Facture introuvable');
        run("UPDATE factures SET statut='payee' WHERE id=?", [(int)$mt[1]]); out(['statut' => 'payee']);
    }
    fail(404, 'Route inconnue');
} catch (Throwable $e) { error_log($e->getMessage()); fail(500, 'Erreur interne du serveur'); }
