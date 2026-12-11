-- Structure de la base MediRDV (MySQL 5.7+ / MariaDB 10.2+). Créez d'abord la base « medirdv » si vous importez à la main.
CREATE TABLE IF NOT EXISTS users(
  id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(120) NOT NULL UNIQUE, pwd VARCHAR(255) NOT NULL,
  role ENUM('patient','medecin') NOT NULL, nom VARCHAR(100) NOT NULL,
  specialite VARCHAR(80), ville VARCHAR(80), adresse VARCHAR(200), tarif DOUBLE, tel VARCHAR(30)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS slots(
  id INT AUTO_INCREMENT PRIMARY KEY, medecin_id INT NOT NULL, debut CHAR(16) NOT NULL,
  UNIQUE KEY uq_slot(medecin_id, debut),
  FOREIGN KEY(medecin_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS rdv(
  id INT AUTO_INCREMENT PRIMARY KEY, medecin_id INT NOT NULL, patient_id INT NOT NULL,
  debut CHAR(16) NOT NULL, motif VARCHAR(300) NOT NULL,
  statut ENUM('confirme','annule','termine') NOT NULL DEFAULT 'confirme',
  actif TINYINT GENERATED ALWAYS AS (IF(statut='annule', NULL, 1)) STORED,
  UNIQUE KEY uq_rdv_actif(medecin_id, debut, actif),
  FOREIGN KEY(medecin_id) REFERENCES users(id), FOREIGN KEY(patient_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS dossiers(
  id INT AUTO_INCREMENT PRIMARY KEY, patient_id INT NOT NULL, auteur_id INT NOT NULL,
  titre VARCHAR(120) NOT NULL, contenu TEXT NOT NULL, cree CHAR(16) NOT NULL,
  FOREIGN KEY(patient_id) REFERENCES users(id), FOREIGN KEY(auteur_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS factures(
  id INT AUTO_INCREMENT PRIMARY KEY, rdv_id INT NOT NULL UNIQUE, montant DOUBLE NOT NULL,
  statut ENUM('impayee','payee') NOT NULL DEFAULT 'impayee', cree CHAR(16) NOT NULL,
  FOREIGN KEY(rdv_id) REFERENCES rdv(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
