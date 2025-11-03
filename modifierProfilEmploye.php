<?php
// Inclusion des fichiers nécessaires pour l'authentification, les notifications, les fonctions utilitaires et la protection CSRF
include 'auth.php';
include 'notif.php';
include 'function.php';
include 'csrf.php';

// Vérification que l'utilisateur est connecté
if (!isset($_SESSION['user']['id'])) {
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

// Initialisation des variables
$id = $_SESSION['user']['id'];
$erreur = '';
$succes = '';

// Récupération des informations actuelles de l'employé depuis la base de données
$stmt = $pdo->prepare("SELECT prenom, nom, telephone, email, user_id FROM employe WHERE id = :id");
$stmt->execute([':id' => $id]);
$employe = $stmt->fetch(PDO::FETCH_ASSOC); // Correction: $employe au lieu de $user
$userId = $employe['user_id'] ?? null;

// Traitement du formulaire de modification
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Récupération et nettoyage des données du formulaire
    $nouveauPrenom = trim($_POST['prenom']);
    $nouveauNom = trim($_POST['nom']); // Ajout de ce champ manquant
    $nouvelEmail = trim($_POST['email']);
    $nouveauTelephone = trim($_POST['telephone']);
    $nouveauMdp = $_POST['password'];

    // Vérifie si l'email est déjà utilisé par un autre employé
    $check = $pdo->prepare("SELECT id FROM employe WHERE email = :email AND id != :id");
    $check->execute([':email' => $nouvelEmail, ':id' => $id]);

    if ($check->fetch()) {
        $erreur = "Cet email est déjà utilisé.";
    } else {
        try {
            // Début de la transaction pour assurer l'intégrité des données
            $pdo->beginTransaction();

            // Mise à jour de la table employe
            $query = "UPDATE employe SET prenom = :prenom, nom = :nom, email = :email, telephone = :telephone";
            $params = [
                ':prenom' => $nouveauPrenom,
                ':nom' => $nouveauNom,
                ':email' => $nouvelEmail,
                ':telephone' => $nouveauTelephone,
                ':id' => $id
            ];

            // Ajout du mot de passe dans la requête si fourni
            if (!empty($nouveauMdp)) {
                $mdpHash = password_hash($nouveauMdp, PASSWORD_DEFAULT);
                $query .= ", password = :password";
                $params[':password'] = $mdpHash;
            }

            $query .= " WHERE id = :id";

            $stmt = $pdo->prepare($query);
            $stmt->execute($params);

            // Mise à jour de la table users si user_id est défini
            if ($userId) {
                $userQuery = "UPDATE users SET email = :email";
                $userParams = [':email' => $nouvelEmail, ':id' => $userId];

                if (!empty($nouveauMdp)) {
                    $userQuery .= ", password = :password";
                    $userParams[':password'] = $mdpHash;
                }

                $userQuery .= " WHERE id = :id";

                $stmtUser = $pdo->prepare($userQuery);
                $stmtUser->execute($userParams);
            }

            // Mise à jour des informations dans la session
            $_SESSION['user'] = array_merge($_SESSION['user'], [
                'prenom' => $nouveauPrenom,
                'nom' => $nouveauNom,
                'email' => $nouvelEmail,
                'telephone' => $nouveauTelephone
            ]);

            // Validation de la transaction
            $pdo->commit();
            $_SESSION['succes'] = "Profil mis à jour avec succès";
            header("Location: compte.php");
            exit;

        } catch (Exception $e) {
            // En cas d'erreur, annulation de la transaction
            $pdo->rollBack();
            $erreur = "Une erreur est survenue : " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="modif.css">
    <title>Modification profil employé</title>
</head>
<body>

<!-- Affichage des messages d'erreur -->
<?php if (!empty($erreur)): ?>
    <div class="erreur"><?= htmlspecialchars($erreur) ?></div>
<?php endif; ?>

<!-- Formulaire de modification du profil employé -->
<form method="POST">
    <?= csrf_input() ?>
    <label>Prénom</label>
    <input type="text" name="prenom" value="<?= htmlspecialchars($employe['prenom'] ?? '') ?>"><br>

    <label>Nom</label>
    <input type="text" name="nom" value="<?= htmlspecialchars($employe['nom'] ?? '') ?>"><br>

    <label>Email</label>
    <input type="email" name="email" value="<?= htmlspecialchars($employe['email'] ?? '') ?>"><br>

    <label>Téléphone</label>
    <input type="text" name="telephone" value="<?= htmlspecialchars($employe['telephone'] ?? '') ?>"><br>

    <label>Nouveau mot de passe (laisser vide pour ne pas changer)</label>
    <input type="password" name="password"><br>

    <button type="submit">Mettre à jour</button>
</form>

</body>
</html>