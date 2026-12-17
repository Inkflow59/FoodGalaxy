<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Annulation d'une commande par le client (cas pratique Miro, R32 à R46) : états, remboursements, promotions, notifications. */
final class Version20261217100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Annulation par le client : état de commande, frais, promotions, remboursements, reversements, notifications';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE commande ADD frais_livraison INT NOT NULL DEFAULT 299, ADD reduction INT NOT NULL DEFAULT 0, ADD code_promo VARCHAR(20) DEFAULT NULL, ADD etat VARCHAR(20) NOT NULL DEFAULT 'passee', ADD acceptee_le DATETIME DEFAULT NULL, ADD recuperee_le DATETIME DEFAULT NULL, ADD livree_le DATETIME DEFAULT NULL, ADD annulee_le DATETIME DEFAULT NULL, ADD motif_annulation VARCHAR(30) DEFAULT NULL");
        // Les valeurs par défaut ne servent qu'aux commandes déjà enregistrées : le mapping n'en déclare pas.
        $this->addSql('ALTER TABLE commande ALTER COLUMN frais_livraison DROP DEFAULT, ALTER COLUMN reduction DROP DEFAULT, ALTER COLUMN etat DROP DEFAULT');
        $this->addSql('ALTER TABLE livraison ADD annulee TINYINT NOT NULL DEFAULT 0, ADD indemnite_annulation INT NOT NULL DEFAULT 0, ADD livreur_prevenu TINYINT NOT NULL DEFAULT 0, ADD livreur_libere TINYINT NOT NULL DEFAULT 0');
        $this->addSql('CREATE TABLE notification_restaurant (id INT AUTO_INCREMENT NOT NULL, commande_id INT NOT NULL, message VARCHAR(255) NOT NULL, creee_le DATETIME NOT NULL, restaurant_id INT NOT NULL, INDEX IDX_10E7B71DB1E7706E (restaurant_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE notification_restaurant ADD CONSTRAINT FK_NOTIF_RESTAURANT FOREIGN KEY (restaurant_id) REFERENCES restaurant (id) ON DELETE CASCADE');
        $this->addSql('CREATE TABLE notification_client (id INT AUTO_INCREMENT NOT NULL, commande_id INT NOT NULL, message VARCHAR(255) NOT NULL, creee_le DATETIME NOT NULL, utilisateur_id INT NOT NULL, INDEX IDX_3E3FA08FB88E14F (utilisateur_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE notification_client ADD CONSTRAINT FK_NOTIF_CLIENT FOREIGN KEY (utilisateur_id) REFERENCES compte (id) ON DELETE CASCADE');
        $this->addSql('CREATE TABLE promotion (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(20) NOT NULL, reduction INT NOT NULL, UNIQUE INDEX uniq_promotion_code (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE utilisation_code (id INT AUTO_INCREMENT NOT NULL, utilisateur_id INT NOT NULL, commande_id INT DEFAULT NULL, rendue TINYINT NOT NULL, promotion_id INT NOT NULL, UNIQUE INDEX uniq_utilisation_commande (commande_id), INDEX IDX_5E81488D139DF194 (promotion_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE utilisation_code ADD CONSTRAINT FK_UTILISATION_PROMOTION FOREIGN KEY (promotion_id) REFERENCES promotion (id)');
        $this->addSql('CREATE TABLE remboursement (id INT AUTO_INCREMENT NOT NULL, commande_id INT NOT NULL, utilisateur_id INT NOT NULL, montant INT NOT NULL, nature VARCHAR(20) NOT NULL, rembourse_le DATETIME NOT NULL, UNIQUE INDEX uniq_remboursement_commande (commande_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE reversement_restaurant (id INT AUTO_INCREMENT NOT NULL, commande_id INT NOT NULL, restaurant_id INT NOT NULL, montant INT NOT NULL, UNIQUE INDEX uniq_reversement_commande (commande_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE notification_client DROP FOREIGN KEY FK_NOTIF_CLIENT');
        $this->addSql('DROP TABLE notification_client');
        $this->addSql('DROP TABLE reversement_restaurant');
        $this->addSql('DROP TABLE remboursement');
        $this->addSql('ALTER TABLE utilisation_code DROP FOREIGN KEY FK_UTILISATION_PROMOTION');
        $this->addSql('DROP TABLE utilisation_code');
        $this->addSql('DROP TABLE promotion');
        $this->addSql('ALTER TABLE notification_restaurant DROP FOREIGN KEY FK_NOTIF_RESTAURANT');
        $this->addSql('DROP TABLE notification_restaurant');
        $this->addSql('ALTER TABLE livraison DROP annulee, DROP indemnite_annulation, DROP livreur_prevenu, DROP livreur_libere');
        $this->addSql('ALTER TABLE commande DROP frais_livraison, DROP reduction, DROP code_promo, DROP etat, DROP acceptee_le, DROP recuperee_le, DROP livree_le, DROP annulee_le, DROP motif_annulation');
    }
}
