<?php
// À exécuter UNE fois dans le navigateur : crée la base, les tables et les 2 comptes.
require __DIR__ . '/config.php';
header('Content-Type: text/html; charset=utf-8');
$lock = __DIR__ . '/install.lock';
if (file_exists($lock)) exit('<p>Déjà installé. Supprimez <code>install.lock</code> pour relancer l\'installation.</p>');
try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db = '`' . str_replace('`', '', DB_NAME) . '`';
    $pdo->exec("CREATE DATABASE IF NOT EXISTS $db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE $db");
    $pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));
    $ins = $pdo->prepare('INSERT IGNORE INTO users(email,pwd,role,nom,specialite,ville,adresse,tarif,tel) VALUES(?,?,?,?,?,?,?,?,?)');
    $ins->execute(['patient@medirdv.mg', password_hash('Patient@2026', PASSWORD_DEFAULT), 'patient', 'Aina Rakoto', null, null, null, null, null]);
    $ins->execute(['docteur@medirdv.mg', password_hash('Docteur@2026', PASSWORD_DEFAULT), 'medecin', 'Dr Rabe Hery', 'Médecin généraliste', 'Antananarivo', 'Analakely', 30000, null]);
    @file_put_contents($lock, date('c'));
    echo '<h2>Installation terminée</h2><p><b>Patient (utilisateur)</b> : patient@medirdv.mg / Patient@2026<br><b>Docteur (administrateur)</b> : docteur@medirdv.mg / Docteur@2026</p><p><a href="index.html">Ouvrir MediRDV</a></p>';
} catch (Throwable $e) {
    http_response_code(500);
    echo '<h2>Échec de l\'installation</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p>Vérifiez que MySQL est démarré et que <code>config.php</code> est correct.</p>';
}
