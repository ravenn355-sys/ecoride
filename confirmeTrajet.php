<?php
// Fichier : confirmeTrajet.php
// Description : Traitement de confirmation d'un trajet terminé
// Auteur : [Nom]
// Date : [Date]

// Importation des bibliothèques pour l'envoi d'emails
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';
include 'csrf.php';

// Vérification que la méthode est bien POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("Méthode non autorisée.");
}

// Vérification CSRF pour prévenir les attaques
if (!isset($_POST['csrf_token']) || !csrf_check($_POST['csrf_token'])) {
    die("Erreur CSRF : action non autorisée !");
}

// Configuration du système de logging
$logFile = 'logs/confirmeTrajet_' . date('Y-m-d') . '.log';
$logMessage = function($message) use ($logFile) {
    $timestamp = date('[Y-m-d H:i:s]');
    $logDir = dirname($logFile);
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    file_put_contents($logFile, $timestamp . ' ' . $message . PHP_EOL, FILE_APPEND);
};

// Début du traitement - log de démarrage
$logMessage("Début du traitement pour trajet_id: " . ($_POST['trajet_id'] ?? 'NULL'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $trajetId = $_POST['trajet_id'] ?? null;

    if ($trajetId) {
        include 'config.php';
        
        try {
            // Connexion à la base de données
            $pdo = new PDO("pgsql:host=$host;dbname=$dbname", $username, $password);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $logMessage("Connexion à la base de données réussie");

            // Début de la transaction pour assurer l'intégrité des données
            $pdo->beginTransaction();
            $logMessage("Transaction SQL démarrée");

            // 1. Récupération des informations du trajet
            $stmtTrajet = $pdo->prepare("SELECT prix, id_utilisateur FROM infos_trajet WHERE id = :id");
            $stmtTrajet->execute([':id' => $trajetId]);
            $trajet = $stmtTrajet->fetch(PDO::FETCH_ASSOC);

            if (!$trajet) {
                throw new Exception("Trajet introuvable avec l'ID: $trajetId");
            }
            $logMessage("Infos trajet récupérées - Prix: {$trajet['prix']}, Conducteur ID: {$trajet['id_utilisateur']}");

            // 2. Récupération du nombre total de places réservées
            $stmtPlaces = $pdo->prepare("
                SELECT COALESCE(SUM(nombre_places), 0) as total_places 
                FROM reservation 
                WHERE trajet_id = :trajet_id AND statut = 'en_cours'
            ");
            $stmtPlaces->execute([':trajet_id' => $trajetId]);
            $placesData = $stmtPlaces->fetch(PDO::FETCH_ASSOC);
            $totalPlaces = $placesData['total_places'];
            $logMessage("Total places réservées: $totalPlaces");

            // 3. Calcul du montant total à créditer au conducteur
            $montantTotal = $trajet['prix'] * $totalPlaces;
            $logMessage("Montant total à créditer: $montantTotal");

            // 4. Mise à jour des crédits du conducteur
            $stmtUpdateCredits = $pdo->prepare("
                UPDATE utilisateurs 
                SET credits = credits + :montant 
                WHERE id = :id_utilisateur
            ");
            $stmtUpdateCredits->execute([
                ':montant' => $montantTotal,
                ':id_utilisateur' => $trajet['id_utilisateur']
            ]);
            $logMessage("Credits mis à jour pour le conducteur");

            // 5. Marquage du trajet comme terminé
            $stmtUpdateTrajet = $pdo->prepare("UPDATE infos_trajet SET statut = 'termine' WHERE id = :id");
            $stmtUpdateTrajet->execute([':id' => $trajetId]);
            $logMessage("Statut du trajet mis à jour à 'termine'");

            // 6. SUPPRESSION DES PRÉFÉRENCES LIÉES AU TRAJET TERMINÉ
            $stmtDeletePreferences = $pdo->prepare("DELETE FROM preferences WHERE trajet_id = :trajet_id");
            $stmtDeletePreferences->execute([':trajet_id' => $trajetId]);
            $deletedRows = $stmtDeletePreferences->rowCount();
            $logMessage("Préférences supprimées: $deletedRows lignes affectées");

            // 7. Mise à jour du statut des réservations
            $stmtUpdateReservations = $pdo->prepare("
                UPDATE reservation SET statut = 'termine' 
                WHERE trajet_id = :trajet_id AND statut = 'en_cours'
            ");
            $stmtUpdateReservations->execute([':trajet_id' => $trajetId]);
            $logMessage("Statut des réservations mis à jour à 'termine'");

            // 8. Sauvegarde dans l'historique JSON
            $historiqueFile = 'historique_trajets.json';
            $data = file_exists($historiqueFile) ? json_decode(file_get_contents($historiqueFile), true) : [];
            $data[] = [
                'id' => $trajetId,
                'id_utilisateur' => $trajet['id_utilisateur'],
                'prix' => $trajet['prix'],
                'places_vendues' => $totalPlaces,
                'montant_total' => $montantTotal,
                'date_confirmation' => date('Y-m-d H:i:s')
            ];
            file_put_contents($historiqueFile, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $logMessage("Historique JSON mis à jour");

            // 9. Récupération des passagers pour envoi d'emails
            $stmtRes = $pdo->prepare("
                SELECT u.email, u.username
                FROM reservation r
                JOIN utilisateurs u ON r.user_id = u.id
                WHERE r.trajet_id = :trajetId
            ");
            $stmtRes->execute([':trajetId' => $trajetId]);
            $reservations = $stmtRes->fetchAll(PDO::FETCH_ASSOC);
            $logMessage("Nombre de passagers à notifier: " . count($reservations));

            // 10. Récupération du nom du chauffeur
            $stmtChauffeur = $pdo->prepare("
                SELECT u.username
                FROM utilisateurs u
                JOIN infos_trajet i ON i.id_utilisateur = u.id
                WHERE i.id = :id
            ");
            $stmtChauffeur->execute([':id' => $trajetId]);
            $chauffeur = $stmtChauffeur->fetch(PDO::FETCH_ASSOC);
            $chauffeurUsername = $chauffeur['username'] ?? 'conducteur';
            $logMessage("Nom du chauffeur: $chauffeurUsername");

            // Validation de la transaction - toutes les opérations ont réussi
            $pdo->commit();
            $logMessage("Transaction SQL validée avec succès");

            // 11. Envoi des emails de notification aux passagers
            $commentLinkBase = "http://localhost/projetECF/ConnexionUtilisateur.php?redirect=PageAvis.php&trajet_id=" . 
                             urlencode($trajetId) . "&user=" . urlencode($chauffeurUsername);

            foreach ($reservations as $user) {
                try {
                    $mail = new PHPMailer(true);
                    // Configuration SMTP pour Gmail
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com';
                    $mail->SMTPAuth   = true;
                    $mail->Username   = 'pierrevincent720@gmail.com';
                    $mail->Password   = 'tnhv khps ljpg inua';
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port       = 587;

                    // Configuration de l'email
                    $mail->setFrom('pierrevincent720@gmail.com', 'ECO RIDE');
                    $mail->addAddress($user['email'], $user['username']);
                    $mail->isHTML(true);
                    $mail->Subject = 'Votre trajet est terminé - Merci de laisser un avis';
                    
                    // Corps de l'email en HTML
                    $mail->Body = '
                        <div style="font-family: Arial, sans-serif; color: #333; padding: 20px;">
                            <h2 style="color: #2e86de;">Bonjour ' . htmlspecialchars($user['username']) . ',</h2>
                            <p>Votre trajet <strong>n°' . htmlspecialchars($trajetId) . '</strong> est terminé.</p>
                            <p>Vous pouvez maintenant laisser un commentaire et une note au conducteur.</p>
                            <a href="' . $commentLinkBase . '" 
                               style="background-color:#2e86de;color:#fff;padding:10px 15px;text-decoration:none;border-radius:5px;">
                               Donner mon avis
                            </a>
                            <p style="margin-top:20px;">Merci de faire confiance à notre plateforme 🙏</p>
                            <hr>
                            <p style="font-size:12px;color:#999;">Ce mail est automatique. Merci de ne pas y répondre.</p>
                        </div>';
                    
                    // Version texte simple de l'email
                    $mail->AltBody = "Bonjour " . $user['username'] . ",\nVotre trajet n°" . $trajetId . " est terminé. Donnez votre avis ici : " . $commentLinkBase;

                    $mail->send();
                    $logMessage("Email envoyé avec succès à: {$user['email']}");
                } catch (Exception $e) {
                    $errorMsg = "Erreur envoi mail à {$user['email']}: " . $e->getMessage();
                    $logMessage($errorMsg);
                    error_log($errorMsg);
                }
            }

            // Redirection vers la page historique après traitement
            $logMessage("Traitement terminé avec succès - Redirection vers historique.php");
            header('Location: historique.php');
            exit;

        } catch (PDOException $e) {
            // Gestion des erreurs PDO
            $errorMsg = "Erreur PDO: " . $e->getMessage();
            $logMessage($errorMsg);
            
            // Annulation de la transaction en cas d'erreur
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
                $logMessage("Transaction annulée");
            }
            
            die($errorMsg);
        } catch (Exception $e) {
            // Gestion des autres exceptions
            $errorMsg = "Erreur: " . $e->getMessage();
            $logMessage($errorMsg);
            die($errorMsg);
        }
    } else {
        $logMessage("Erreur: trajet_id non fourni");
        die("Erreur: trajet_id non fourni");
    }
} else {
    $logMessage("Erreur: Méthode de requête non autorisée");
    die("Erreur: Méthode non autorisée");
}