<?php
// Démarrage de la session et inclusion de la protection CSRF
session_start();
include 'csrf.php';

// Vérification que l'utilisateur est connecté
if (!isset($_SESSION['user'])) {
    header('Location: connexion.php');
    exit;
}

// Vérification que la méthode de requête est POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("Méthode non autorisée.");
}

// Vérification CSRF pour prévenir les attaques
if (!isset($_POST['csrf_token']) || !csrf_check($_POST['csrf_token'])) {
    die("Erreur CSRF : action non autorisée !");
}

// Traitement du formulaire de choix de statut
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['statut'])) {
    $statutChoisi = $_POST['statut'];

    // Récupération des informations utilisateur depuis la session
    $email = $_SESSION['user']['email'];
    $password = $_SESSION['user']['password'];
    $username = $_SESSION['user']['username'];

    // Vérification que le mot de passe et le nom d'utilisateur sont définis
    if (empty($password) || empty($username)) {
        echo "Erreur : Le mot de passe ou le nom d'utilisateur n'est pas défini.";
        exit;
    }

    // Inclusion du fichier de configuration de la base de données
    include 'config.php';

    try {
        // Connexion à la base de données PostgreSQL
        $pdo = new PDO("pgsql:host=$host;dbname=$dbname", $username, $password);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // Vérifier si utilisateur existe par email
        $stmtCheck = $pdo->prepare("SELECT id FROM utilisateurs WHERE email = :email");
        $stmtCheck->execute([':email' => $email]);
        $user = $stmtCheck->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            // Utilisateur existe => UPDATE du statut
            $stmtUpdate = $pdo->prepare("UPDATE utilisateurs SET statut = :statut WHERE id = :id");
            $stmtUpdate->execute([
                ':statut' => $statutChoisi,
                ':id' => $user['id']
            ]);
            $userId = $user['id'];
        } else {
            // Pas d'utilisateur => INSERT complet
            $stmtInsert = $pdo->prepare("INSERT INTO utilisateurs (username, email, password, statut) VALUES (:username, :email, :password, :statut) RETURNING id");
            $stmtInsert->execute([
                ':username' => $username,
                ':email' => $email,
                ':password' => $password,
                ':statut' => $statutChoisi
            ]);
            // Récupérer l'id nouvellement créé
            $userId = $stmtInsert->fetchColumn();
        }

        // Mise à jour de la session avec l'ID utilisateur et le statut
        $_SESSION['user']['id'] = $userId;
        $_SESSION['user']['statut'] = $statutChoisi;

    } catch (PDOException $e) {
        echo "Erreur : " . $e->getMessage();
        exit;
    }

    // Redirection selon le statut choisi
    switch ($statutChoisi) {
        case 'chauffeur':
            header("Location: CompteUtilisateurChauffeur.php");
            break;
        case 'passager':
            header("Location: CompteUtilisateurPassager.php");
            break;
        case 'passager_chauffeur':
            header("Location: CompteUtilisateurPassagerChauffeur.php");
            break;
        default:
            header("Location: choixStatut.php");
            break;
    }
    exit;
} else {
    // Redirection vers la page de choix de statut si aucune donnée valide
    header("Location: choixStatut.php");
    exit;
}