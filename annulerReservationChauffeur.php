<?php
// Démarrage de la session
session_start();
// Vérification que l'utilisateur est connecté
if (!isset($_SESSION['user'])) {
    die("Accès refusé.");
}

// Inclusion des fichiers de configuration et de sécurité
include 'config.php';
include 'csrf.php';

// Vérification que la méthode est POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("Méthode non autorisée.");
}

// Vérification du token CSRF
if (!isset($_POST['csrf_token']) || !csrf_check($_POST['csrf_token'])) {
    die("Erreur CSRF : action non autorisée !");
}

try {
    // Connexion à la base de données
    $pdo = new PDO("pgsql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Traitement de l'annulation
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Récupération des données du formulaire
        $trajet_id = $_POST['trajet_id'] ?? null;
        $action = $_POST['action'] ?? null;

        // Vérification des données
        if (!$trajet_id || $action !== 'annuler') {
            die("Données manquantes ou action non valide.");
        }

        // 1. Suppression des préférences liées au trajet
        $stmtPref = $pdo->prepare("DELETE FROM preferences WHERE trajet_id = ?");
        $stmtPref->execute([$trajet_id]);

        // 2. Suppression des réservations liées au trajet
        $stmtRes = $pdo->prepare("DELETE FROM reservation WHERE trajet_id = ?");
        $stmtRes->execute([$trajet_id]);

        // 3. Suppression du trajet lui-même
        $stmtTrajet = $pdo->prepare("DELETE FROM infos_trajet WHERE id = ?");
        $stmtTrajet->execute([$trajet_id]);

        // Note : Possibilité d'ajouter des notifications aux passagers ici

        // Redirection vers la page des trajets individuels
        header("Location: TrajetIndividuelle.php");
        exit;
    } else {
        die("Méthode non autorisée.");
    }
} catch (PDOException $e) {
    // Gestion des erreurs
    die("Erreur : " . $e->getMessage());
}
?>