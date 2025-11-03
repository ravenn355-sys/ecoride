<?php
// Inclusion des fichiers nécessaires pour l'authentification, la configuration, la sécurité et la protection CSRF
include 'auth.php';
include 'config.php';
include 'headerProtection.php';
include 'csrf.php';

// Vérification que la méthode de requête est POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("Méthode non autorisée.");
}

// Vérification CSRF pour prévenir les attaques
if (!isset($_POST['csrf_token']) || !csrf_check($_POST['csrf_token'])) {
    die("Erreur CSRF : action non autorisée !");
}

// Initialisation des variables pour les messages
$error_message = '';
$success_message = '';

try {
    // Connexion à la base de données PostgreSQL
    $pdo = new PDO("pgsql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Récupération des données du véhicule à modifier
    if (isset($_GET['id'])) {
        $stmt = $pdo->prepare("SELECT * FROM vehicules WHERE id = :id AND user_id = :user_id");
        $stmt->execute([
            ':id' => $_GET['id'],
            ':user_id' => $_SESSION['user']['id']
        ]);
        $vehicule = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Vérification que le véhicule existe et appartient à l'utilisateur
        if (!$vehicule) {
            $_SESSION['message'] = "Véhicule non trouvé";
            header("Location: compte.php");
            exit();
        }
    } else {
        $_SESSION['message'] = "Aucun véhicule spécifié";
        header("Location: compte.php");
        exit();
    }

    // Traitement du formulaire de modification
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Action de modification du véhicule
        if (isset($_POST['action']) && $_POST['action'] === 'modifier') {
            // Traitement de la modification
            $data = [
                ':marque' => $_POST['marque'],
                ':modele' => $_POST['modele'],
                ':couleur' => $_POST['couleur'],
                ':plaque' => $_POST['plaque'],
                ':id' => $_POST['vehicule_id'],
                ':user_id' => $_SESSION['user']['id']
            ];

            $stmt = $pdo->prepare("
                UPDATE vehicules SET 
                    marque = :marque,
                    modele = :modele, 
                    couleur = :couleur,
                    plaque_immatriculation = :plaque
                WHERE id = :id AND user_id = :user_id
            ");
            
            if ($stmt->execute($data)) {
                $_SESSION['message'] = "Véhicule modifié avec succès";
                header("Location: compte.php");
                exit();
            }
        }

        // Action de suppression du véhicule
        if (isset($_POST['action']) && $_POST['action'] === 'supprimer') {
            try {
                // Vérifier si tous les trajets associés sont terminés
                $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM infos_trajet WHERE id_vehicule = :id_vehicule AND statut != 'termine'");
                $stmt_check->execute([':id_vehicule' => $_POST['vehicule_id']]);
                $trajets_non_termines = $stmt_check->fetchColumn();
                
                // Si aucun trajet non terminé, procéder à la suppression
                if ($trajets_non_termines == 0) {
                    // Commencer une transaction pour assurer l'intégrité des données
                    $pdo->beginTransaction();
                    
                    // 1. Dissocier les clés étrangères dans la table avis
                    $stmt_dissocier_avis = $pdo->prepare("
                        UPDATE avis 
                        SET id_trajet = NULL 
                        WHERE id_trajet IN (
                            SELECT id FROM infos_trajet WHERE id_vehicule = :id_vehicule
                        )
                    ");
                    $stmt_dissocier_avis->execute([':id_vehicule' => $_POST['vehicule_id']]);
                    
                    // 2. Dissocier les clés étrangères dans la table infos_trajet
                    $stmt_dissocier_trajets = $pdo->prepare("
                        UPDATE infos_trajet 
                        SET id_vehicule = NULL 
                        WHERE id_vehicule = :id_vehicule
                    ");
                    $stmt_dissocier_trajets->execute([':id_vehicule' => $_POST['vehicule_id']]);
                    
                    // 3. Enfin supprimer le véhicule
                    $stmt_delete_vehicule = $pdo->prepare("DELETE FROM vehicules WHERE id = :id AND user_id = :user_id");
                    $stmt_delete_vehicule->execute([
                        ':id' => $_POST['vehicule_id'],
                        ':user_id' => $_SESSION['user']['id']
                    ]);
                    
                    // Valider la transaction
                    $pdo->commit();
                    
                    $_SESSION['message'] = "Véhicule supprimé avec succès. Les trajets associés ont été dissociés.";
                    header("Location: compte.php");
                    exit();
                } else {
                    $error_message = "Impossible de supprimer ce véhicule car il est associé à des trajets non terminés.";
                }
                
            } catch (PDOException $e) {
                // En cas d'erreur, annuler la transaction
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error_message = "Erreur lors de la suppression: " . $e->getMessage();
            }
        }
    }
} catch (PDOException $e) {
    $error_message = "Erreur de base de données : " . $e->getMessage();
}

// Vérifier si on peut supprimer le véhicule (tous les trajets doivent être terminés)
$can_delete = true;
try {
    $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM infos_trajet WHERE id_vehicule = :id_vehicule AND statut != 'termine'");
    $stmt_check->execute([':id_vehicule' => $vehicule['id']]);
    $trajets_non_termines = $stmt_check->fetchColumn();
    $can_delete = ($trajets_non_termines == 0);
} catch (PDOException $e) {
    $can_delete = false;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier le véhicule</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="modif.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="website icon" type="png" href="Images/icon.png">
</head>
<body>
    <div class="container">
        <div class="form-container">
            <!-- Affichage des messages d'erreur -->
            <?php if (!empty($error_message)): ?>
                <div class="alert">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?>
                </div>
            <?php endif; ?>
            
            <!-- Formulaire de modification du véhicule -->
            <form method="POST">
                <?= csrf_input() ?>
                <input type="hidden" name="vehicule_id" value="<?= $vehicule['id'] ?? '' ?>">
                
                <label>Marque:</label>
                <input type="text" name="marque" value="<?= htmlspecialchars($vehicule['marque'] ?? '') ?>" required>
                
                <label>Modèle:</label>
                <input type="text" name="modele" value="<?= htmlspecialchars($vehicule['modele'] ?? '') ?>" required>
                
                <label>Couleur:</label>
                <input type="text" name="couleur" value="<?= htmlspecialchars($vehicule['couleur'] ?? '') ?>">
                
                <label>Plaque d'immatriculation:</label>
                <input type="text" name="plaque" value="<?= htmlspecialchars($vehicule['plaque_immatriculation'] ?? '') ?>" required>
                
                <div class="buttons">
                    <!-- Bouton pour enregistrer les modifications -->
                    <button type="submit" name="action" value="modifier" class="btn btn-primary">
                        Enregistrer
                    </button>
                    
                    <!-- Bouton pour supprimer le véhicule (conditionnel) -->
                    <?php if ($can_delete): ?>
                        <button type="submit" name="action" value="supprimer" class="btn btn-danger" onclick="return confirm('Êtes-vous sûr de vouloir supprimer ce véhicule ? Les trajets associés seront dissociés (conservés mais sans véhicule attribué). Cette action est irréversible.')">
                            Supprimer
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn btn-danger" disabled title="Impossible de supprimer - des trajets sont encore en cours">
                            Supprimer (non disponible)
                        </button>
                        <div class="info-box">
                            <i class="fas fa-info-circle"></i> Vous ne pouvez pas supprimer ce véhicule car il est associé à des trajets non terminés.
                        </div>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>
</body>
</html>