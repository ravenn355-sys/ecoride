<?php
// Fichier : CompteUtilisateurPassagerChauffeur.php
// Description : Page de profil pour les utilisateurs avec statut "passager-chauffeur"
// Auteur : [Nom]
// Date : [Date]

// Inclusion des fichiers nécessaires
include 'auth.php';              // Vérification de l'authentification
include 'infosCompteChauffeur.php'; // Informations spécifiques chauffeur
include 'notif.php';             // Gestion des notifications
include 'function.php';           // Fonctions utilitaires
include 'config.php';             // Configuration base de données
include 'csrf.php';               // Protection CSRF

try {
    // Connexion à la base de données PostgreSQL
    $pdo = new PDO("pgsql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Récupération de l'ID utilisateur depuis la session
    $userId = $_SESSION['user']['id'] ?? null;
    $userConnecte = $_SESSION['user'];

    // Vérification de l'autorisation
    if (!$userId) {
        header('HTTP/1.1 401 Unauthorized');
        echo json_encode(['success' => false, 'error' => 'Non autorisé']);
        exit;
    }

    // Gestion de la consultation de profil via différents paramètres
    if (isset($_GET['id'])) {
        // Consultation par ID utilisateur
        $profil_id = (int)$_GET['id'];
        $stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE id = :id");
        $stmt->execute([':id' => $profil_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            die("Utilisateur introuvable.");
        }
        $est_proprietaire = ($profil_id === $userId);
    } elseif (isset($_GET['pseudo'])) {
        // Consultation par pseudo
        $pseudo = $_GET['pseudo'];
        $stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE username = :username");
        $stmt->execute([':username' => $pseudo]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            die("Utilisateur introuvable.");
        }
        $profil_id = $user['id'];
        $est_proprietaire = ($profil_id === $userId);
    } else {
        // Consultation de son propre profil
        $profil_id = $userId;
        $est_proprietaire = true;
        $stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE id = :id");
        $stmt->execute([':id' => $profil_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            die("Utilisateur introuvable.");
        }
    }

    $est_visiteur = !$est_proprietaire;

    // Récupération des avis sur l'utilisateur (en tant que chauffeur)
    $stmtAvis = $pdo->prepare("
        SELECT 
            a.*,
            u.username AS auteur_username
        FROM avis a
        JOIN infos_trajet t ON a.id_trajet = t.id
        JOIN utilisateurs u ON a.id_utilisateur = u.id
        WHERE t.id_utilisateur = :id_chauffeur
        AND a.id_utilisateur != t.id_utilisateur
        ORDER BY a.id DESC
    ");
    $stmtAvis->execute([':id_chauffeur' => $profil_id]);
    $avis = $stmtAvis->fetchAll(PDO::FETCH_ASSOC);

    // Récupération de la note moyenne depuis la table utilisateurs
    $stmtNote = $pdo->prepare("SELECT note FROM utilisateurs WHERE id = :id");
    $stmtNote->execute([':id' => $profil_id]);
    $noteData = $stmtNote->fetch(PDO::FETCH_ASSOC);
    $noteMoyenne = $noteData['note'] ?? null;

    // Récupération des crédits
    $stmtCredits = $pdo->prepare('SELECT credits FROM utilisateurs WHERE id = :id');
    $stmtCredits->execute([':id' => $profil_id]);
    $userCredits = $stmtCredits->fetch(PDO::FETCH_ASSOC);

    // Récupération des véhicules
    $stmtVehicules = $pdo->prepare("SELECT * FROM vehicules WHERE user_id = :id");
    $stmtVehicules->execute([':id' => $profil_id]);
    $vehicules = $stmtVehicules->fetchAll(PDO::FETCH_ASSOC);

    // Récupération des préférences (évite les doublons)
    $stmtPreferences = $pdo->prepare("SELECT id, texte FROM preferences WHERE user_id = :id ORDER BY id DESC");
    $stmtPreferences->execute([':id' => $profil_id]);
    $results = $stmtPreferences->fetchAll(PDO::FETCH_ASSOC);

    $preferences = [];
    $seen = [];
    foreach ($results as $row) {
        if (!in_array($row['texte'], $seen)) {
            $preferences[] = $row['texte'];
            $seen[] = $row['texte'];
        }
    }
    

} catch (PDOException $e) {
    die("Erreur de base de données : " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="CompteUtilisateur.css?v=<?= time() ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&display=swap" rel="stylesheet">
    <link rel="website icon" type="png" href="Images/icon.png">
    <title>Compte utilisateur Passager-Chauffeur</title>
</head>
<body>
    <header>
        <!-- Structure du header similaire aux autres pages -->
        <div class="space">
            <div class="accueil">
              <span class="logo">ECO RIDE</span>
              <a href="accueil.php" class="menu-principal" id="menu-principal">Accueil</a>
              
              <!-- Section notifications pour utilisateurs -->
              <?php if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'utilisateur'): ?>
                     <div>
                <div class="notif-container">
                    <!-- Icône de notification avec badge -->
                    <div class="bellNotif" id="toggleNotifications">
                        <i class="fas fa-bell"></i>
                        <?php if ($notificationCount > 0): ?>
                            <span class="notif-badge"><?= $notificationCount ?></span>
                        <?php endif; ?>
                    </div>

                    <!-- Affichage des notifications -->
                    <?php if (!empty($notifications)): ?>
                        <div class="notification" id="notificationMenu">
                            <?php foreach ($notifications as $notif): ?>
                                <div class="notif-item">
                                    <div class="notif-header">
                                        <div>
                                            <span><strong>Trajet n° <?= htmlspecialchars($notif['numero_trajet']) ?></strong></span>
                                        </div>
                                        <div>
                                            <a class="linkCovoit" href="pageCovoiturageNotif.php?id=<?= $notif['trajet_id'] ?>">Détails...</a>
                                        </div>
                                    </div>  
                                    <span><?= htmlspecialchars($notif['username']) ?> à réservé votre trajet <?=  extraireVille(htmlspecialchars($notif['adresse_depart'])) ?> -> 
                                    <?= extraireVille(htmlspecialchars($notif['adresse_arrive'])) ?> du <?= formatDate(htmlspecialchars($notif['date_depart'])) ?></span>
                                    <!-- Formulaire pour accepter/refuser les demandes -->
                                    <form method="POST" action="traiter_demande.php">
                                        <?= csrf_input() ?>
                                        <input type="hidden" name="reservation_id" value="<?= htmlspecialchars($notif['reservation_id']) ?>">
                                        <input type="hidden" name="notification_id" value="<?= htmlspecialchars($notif['id']) ?>">
                                        <div class="button-container">
                                            <button type="submit" name="action" value="accepter" class="buttonNotif">Accepter</button>
                                            <button type="submit" name="action" value="refuser" class="buttonNotif">Refuser</button>
                                        </div>
                                    </form>
                                    <div class="notif-container">
                                        <hr class="notif-separator">
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="notification" id="notificationMenu">
                            <p>Aucune nouvelle demande</p>
                        </div>
                    <?php endif; ?>
                </div> 
            </div>
            <?php endif; ?>
            </div>
            
            <!-- Navigation utilisateur -->
            <div>
                <div class="nav">
                    <div class="ContainerTitleNavConnect" id="Nav">
                      <span class="titleNav">
                          <img src="Images/flecheMenu.svg" id="ImageIcon" alt="" class="ImgFlecheMenu">
                          <img src="Images/profil.svg" alt="pas d'image" class="userNav">
                      </span>
                    </div>
                    <div class="InsideNav" id="InsideNav">
                        <!-- Menu selon le type d'utilisateur -->
                        <?php if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'employe'): ?>
                            <a href="#" class="linkNav"><?= htmlspecialchars($employe['prenom']) ?></a>
                            <a href="<?= htmlspecialchars($lienCompte) ?>" class="linkNav">Mon compte</a>
                            <a href="logout.php" class="linkNav">Déconnexion</a>
                        <?php elseif (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin'): ?>
                            <a href="#" class="linkNav">Admin</a>
                            <a href="<?= htmlspecialchars($lienCompte) ?>" class="linkNav">Compte Admin</a>
                            <a href="logoutAdmin.php" class="linkNav">Déconnexion</a>
                        <?php else: ?>
                            <a href="#" class="linkNav"><?= htmlspecialchars($userConnecte['username']) ?></a>
                            <a href="<?= htmlspecialchars($lienCompte) ?>" class="linkNav">Mon compte</a>
                            <a href="TrajetIndividuelle.php" class="linkNav">Mes trajets</a>
                            <a href="historique.php" class="linkNav">Historique</a>
                            <a href="logout.php" class="linkNav">Déconnexion</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>     
        
        <!-- Menu burger et sidebar (structure standard) -->
        <div id="main">
          <button class="openbtn" id="buttonAside"><img src="Images/burger.svg" alt=""></button>
        </div>
        <div class="sidebar" id="mySidebar">
            <!-- Contenu de la sidebar selon le type d'utilisateur -->
            <?php if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'employe'): ?>
                <!-- Sidebar employé -->
            <?php elseif (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin'): ?>
                <!-- Sidebar admin -->
            <?php else: ?>
                <!-- Sidebar utilisateur standard -->
                <a href="#" class="closebtn" id="closebtn">×</a>
                <a href="#"><?= htmlspecialchars($userConnecte['username']) ?></a>
                <a href="accueil.php">Accueil</a>
                <a href="TrajetIndividuelle.php">Mes trajets</a>
                <a href="historique.php">Historique</a>
                <a href="contact.php">Contact</a>
                <a href="MentionsLegales.php">Mentions Legales</a>
                <hr class="color">
                <a href="<?= htmlspecialchars($lienCompte) ?>">Mon compte</a>
                <a href="logout.php">Déconnexion</a>
            <?php endif; ?>
            
            <!-- Liens réseaux sociaux -->
            <div class="ReseauxRow">
                <a href="https://www.youtube.com/" class="gapReseauxPop" target="_blank"><i class="fab fa-youtube"></i></a>
                <a href="https://www.instagram.com/" class="gapReseauxPop" target="_blank"><i class="fab fa-instagram"></i></a>
                <a href="https://x.com/?lang=fr&mx=2" class="gapReseauxPop" target="_blank"><i class="fa-brands fa-x-twitter"></i></a>
                <a href="https://fr.pinterest.com/" class="gapReseauxPop" target="_blank"><i class="fab fa-pinterest"></i></a>
            </div>
        </div>
    </header>
    
    <main id="pop">
        <!-- Affichage du profil selon si c'est le propriétaire ou un visiteur -->
        <?php if ($est_proprietaire): ?>
            <!-- Vue propriétaire du compte - avec toutes les fonctionnalités -->
            <div class="account">
                <div class="row1 col1">
                    <div class="infos-user">
                        <img src="Images/profil.svg" alt="pas d'image" class="user">
                        <div class="size2">
                            <div class="ecart">
                                <span class="name"><?= htmlspecialchars($user['username']) ?></span>
                                <!-- Affichage de la note moyenne -->
                                <span class="note">
                                    ★ <?= $noteMoyenne !== null ? htmlspecialchars(entierOuDecimal(number_format($noteMoyenne, 2))) : '--' ?>/5
                                </span>
                            </div>
                            <div>
                                <span class="statut">Passager-Chauffeur</span>
                                <!-- Lien pour changer de statut -->
                                <a href="choixStatut.php" class="linkText">Changer</a>
                            </div>
                        </div>
                    </div> 
                    <div class="ecart2">
                        <a href="#" class="linkText">Changer de photo</a>
                        <span class="email"><?= htmlspecialchars($user['email']) ?></span>
                    </div>
                    <!-- Liens pour modifier le profil et ajouter du contenu -->
                    <div>
                        <a href="modifierProfilUtilisateur.php" class="linkText">Modifier mon profil</a>
                    </div>
                    <div>
                        <a href="InfosTrajetChauffeur.php" class="travel">Ajouter un voyage <img src="Images/plus.svg" class="imgPlus" alt=""></a>
                    </div>
                    <div>
                        <a href="infosChauffeur.php" class="travel">Ajouter un vehicule <img src="Images/plus.svg" class="imgPlus" alt=""></a>
                    </div>
                    
                    <!-- Section avec toutes les informations du profil -->
                    <div class="col2">
                        <hr class="line">
                        
                        <!-- Section Avis -->
                        <div class="div1">
                            <span class="title1">Avis</span>
                            <?php if (!empty($avis)): ?>
                                <?php foreach ($avis as $a): ?>
                                    <div>
                                        <span class="text_div1">
                                            <?= !empty($a['texte']) ? htmlspecialchars($a['texte']) : '' ?>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                                <!-- Lien pour voir plus d'avis -->
                                <a href="PageAvis.php?user=<?= urlencode($user['username']) ?>">plus d'avis ...</a>
                            <?php else: ?>
                                <p class="text_div1">Aucun avis trouvé.</p>
                            <?php endif; ?>
                        </div>
                        
                        <hr class="line">
                        
                        <!-- Section Conducteur/Véhicules -->
                        <div class="div2">
                            <span class="title2">Conducteur</span>
                            <?php if (!empty($vehicules)): ?>
                                <?php foreach ($vehicules as $v): ?>
                                    <div class="col3">
                                        <span class="textVehicule">Véhicule : <?= htmlspecialchars($v['marque']) ?> <?= htmlspecialchars($v['modele']) ?> - <?= htmlspecialchars($v['couleur']) ?></span>
                                        <span class="textVehicule">Plaque : <?= htmlspecialchars($v['plaque_immatriculation']) ?></span>
                                        <!-- Lien pour modifier le véhicule -->
                                        <div>
                                            <a href="modifier_vehicule.php?id=<?= htmlspecialchars($v['id']) ?>" class="btn-modifier">
                                                <i class="fas fa-edit"></i> Modifier
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="text_div1">Aucun véhicule enregistré pour le moment.</p>
                            <?php endif; ?>
                        </div>

                        <hr class="line">
                        
                        <!-- Section Préférences -->
                        <div class="div3">
                            <span class="title3">Préférences</span>
                            <div class="col4">
                                <?php foreach ($preferences as $pref) : ?>
                                    <span class="text_div3"><?= htmlspecialchars($pref) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <hr class="line">
                        
                        <!-- Section Crédits -->
                        <div class="div3">
                            Credits : <?= htmlspecialchars($userCredits['credits'] ?? '0') ?>
                        </div>
                        <div>
                            <a href="#" class="travel">Ajouter des crédits <img src="Images/plus.svg" class="imgPlus" alt=""></a>
                        </div>
                        
                        <hr class="line">
                        
                        <!-- Lien de suppression du compte -->
                        <div class="delete">
                            <a href="deleteAccount.php" class="del">Supprimer le compte</a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($est_visiteur): ?>
            <!-- Vue visiteur du compte - informations limitées -->
            <div class="account">
                <div class="row1 col1">
                    <div class="infos-user">
                        <img src="Images/profil.svg" alt="pas d'image" class="user">
                        <div class="size2">
                            <div class="ecart">
                                <span class="name"><?= htmlspecialchars($user['username']) ?></span>
                                <!-- Affichage de la note moyenne -->
                                <span>
                                    ★ <?= $noteMoyenne !== null ? htmlspecialchars(entierOuDecimal(number_format($noteMoyenne, 2))) : '--' ?>/5
                                </span>
                            </div>
                            <div>
                                <span class="statut">Passager-Chauffeur</span>
                            </div>
                        </div>
                    </div> 
                    <div>
                        <span class="email"><?= htmlspecialchars($user['email']) ?></span>
                    </div>
                    
                    <!-- Bouton d'envoi de message pour les utilisateurs connectés -->
                    <?php if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'utilisateur'): ?>
                        <div class="sur_container">
                            <div class="container_send_message">
                                <a href="#" class="send_message" 
                                   onclick="openChatWithAnimation(<?= $profil_id ?>, '<?= addslashes($user['username']) ?>'); event.preventDefault();">
                                    Envoyer un message <img src="Images/message.svg" class="imgPlus" alt="">
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Section informations (version visiteur) -->
                    <div class="col2">
                        <hr class="line">
                        
                        <!-- Section Avis -->
                        <div class="div1">
                            <span class="title1">Avis</span>
                            <?php if (!empty($avis)): ?>
                                <?php foreach ($avis as $a): ?>
                                    <div>
                                        <span class="text_div1">
                                            <?= !empty($a['texte']) ? htmlspecialchars($a['texte']) : '' ?>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                                <a href="PageAvis.php?user=<?= urlencode($user['username']) ?>">plus d'avis ...</a>
                            <?php else: ?>
                                <p class="text_div1">Aucun avis trouvé.</p>
                            <?php endif; ?>
                        </div>
                        
                        <hr class="line">
                        
                        <!-- Section Conducteur/Véhicules (version lecture seule) -->
                        <div class="div2">
                            <span class="title2">Conducteur</span>
                            <?php if (!empty($vehicules)): ?>
                                <?php foreach ($vehicules as $v): ?>
                                    <div class="col3">
                                        <span class="textVehicule">Véhicule : <?= htmlspecialchars($v['marque']) ?> <?= htmlspecialchars($v['modele']) ?> - <?= htmlspecialchars($v['couleur']) ?></span>
                                        <span class="textVehicule">Plaque : <?= htmlspecialchars($v['plaque_immatriculation']) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="text_div1">Aucun véhicule enregistré pour le moment.</p>
                            <?php endif; ?>
                        </div>

                        <hr class="line">
                        
                        <!-- Section Préférences -->
                        <div class="div3">
                            <span class="title3">Préférences</span>
                            <div class="col4">
                                <?php foreach ($preferences as $pref) : ?>
                                    <span class="text_div3"><?= htmlspecialchars($pref) ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        
                        <hr class="line">
                        
                        <!-- Lien de suppression pour les administrateurs -->
                        <?php if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin'): ?>
                            <div class="delete">
                                <a href="deleteAccount.php?username=<?= urlencode($user['username']) ?>" class="del">Supprimer le compte</a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </main>
     <!-- Widget de messagerie pour les utilisateurs connectés -->
    <?php if (isset($_SESSION['user']) && $_SESSION['user']['role'] === 'utilisateur'): ?>
        <!-- Bulle de messagerie flottante -->
        <div id="chat-widget">
            <!-- Icône + compteur de messages non lus -->
            <div id="chat-notif">
                <i class="fas fa-comment-dots"></i>
                <span id="unread-count"></span>
            </div>

            <!-- Fenêtre de chat -->
            <div id="chat-box" class="hidden">
                <div class="chat-sidebar">
                    <!-- Liste des conversations -->
                    <div id="conversation-list"></div>
                </div>
                <div class="chat-main">
                    <div class="chat-header">
                        <div id="chat-header">Discussion</div>
                        <!-- Bouton de fermeture -->
                        <div id="closebtnMess" class="close">X</div>
                    </div>
                    <!-- Container des messages -->
                    <div id="message-container" class="scrollable-chat"></div>
                    <!-- Formulaire d'envoi de message -->
                    <form id="chat-form">
                        <?= csrf_input() ?>
                        <input type="text" id="chat-input" placeholder="Votre message...">
                        <button type="submit" class="button_chat">>></button>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>
    
    <footer> 
        <!-- Pied de page standard -->
        <div>
            <a href="MentionsLegales.php" class="mentions-legales">mentions légales</a>
            <a href="contact.php" class="mentions-legales">contact</a>
        </div>
        <div>
            <!-- Liens vers les réseaux sociaux -->
            <a href="https://www.youtube.com/" class="gapReseaux" target="_blank"><i class="fab fa-youtube"></i></a>
            <a href="https://www.instagram.com/" class="gapReseaux" target="_blank"><i class="fab fa-instagram"></i></a>
            <a href="https://x.com/?lang=fr&mx=2" class="gapReseaux" target="_blank"><i class="fa-brands fa-x-twitter"></i></a>
            <a href="https://fr.pinterest.com/" class="gapReseaux" target="_blank"><i class="fab fa-pinterest"></i></a>
        </div>
    </footer>
    <script src="menu.js"></script>
    <script src="notif.js"></script>
     <script>
      document.addEventListener("DOMContentLoaded", () => {
    const chatWidget = document.getElementById('chat-widget');
    const chatNotif = document.getElementById('chat-notif');
    const chatBox = document.getElementById('chat-box');
    const unreadCount = document.getElementById('unread-count');
    const closeBtnMess = document.getElementById('closebtnMess');

    // Ouvrir la messagerie
    chatNotif.addEventListener('click', () => {
        chatBox.classList.remove('hidden');
        chatNotif.classList.add('hidden');
        
    });

    // Fermer la messagerie
    closeBtnMess.addEventListener('click', () => {
        chatBox.classList.add('hidden');
        chatNotif.classList.remove('hidden');
    });

    // Mise à jour du compteur non lus
    function updateUnreadCount() {
        fetch("get_unread_count.php")
            .then(res => res.json())
            .then(data => {
                if (data.unread > 0) {
                    unreadCount.textContent = data.unread;
                    unreadCount.style.display = "inline";
                } else {
                    unreadCount.style.display = "none";
                }
            });
    }

    updateUnreadCount();                      // au chargement
    setInterval(updateUnreadCount, 20000);    // toutes les 20 secondes
});

let currentChatUserId = null;
let currentUserId = <?= json_encode($_SESSION['user']['id']) ?>;
let polling = null;
const conversationList = document.getElementById("conversation-list");

async function openChat(userId, username = null) {
    // Sauvegarde de l'état précédent
    const previousChat = currentChatUserId;
    
    currentChatUserId = userId;
    document.getElementById("message-container").innerHTML = "";
    lastMessageDate = null;

    // Toujours afficher la bulle
    document.getElementById('chat-box').classList.remove('hidden');
    document.getElementById('chat-notif').classList.add('hidden');
    document.getElementById("chat-header").textContent = username || "Discussion";

    try {
        // Marquer comme lus dans MongoDB
        const response = await fetch("mark_message_read.php", {
            method: "POST",
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: `from_user_id=${userId}`
        });
        
        if (!response.ok) throw new Error("Échec de la mise à jour");

        // Supprimer le badge visuel
        const badge = document.querySelector(`.avatar-container[data-userid="${userId}"] .unread-badge`);
        if (badge) badge.remove();
        
        // Mettre à jour le compteur global
        updateUnreadCount();

        // Charger les messages
        const messagesResponse = await fetch(`get_messages.php?with=${userId}`);
        const messages = await messagesResponse.json();
        
        messages.forEach(msg => {
            appendMessage(msg.message, msg.sender_id === currentUserId, msg.timestamp);
        });
    } catch (error) {
        console.error("Erreur:", error);
    }
}


function formatTime(ts) {
    const date = new Date(ts);
    if (isNaN(date.getTime())) return "";

    const hours = date.toLocaleTimeString("fr-FR", {
        hour: "2-digit",
        minute: "2-digit",
        hour12: false,
        timeZone: "Europe/Paris" // important si serveur est en UTC
    });
    return hours;
}


let lastMessageDate = null;

function appendMessage(text, sentByUser = true, timestamp = null, senderUsername = null) {
    const container = document.getElementById("message-container");

    if (timestamp) {
        const dateObj = new Date(timestamp);
        const currentDate = dateObj.toDateString(); // "Wed Jul 10 2025"

        if (lastMessageDate !== currentDate) {
            // Ajouter un séparateur de date
            const dateSeparator = document.createElement("div");
            dateSeparator.className = "chat-date-separator";
            dateSeparator.textContent = formatDateForSeparator(dateObj);
            container.appendChild(dateSeparator);

            lastMessageDate = currentDate;
        }
    }

    const div = document.createElement("div");
    div.className = sentByUser ? "message message-sent" : "message message-received";

    if (!sentByUser && senderUsername) {
        const nameDiv = document.createElement("div");
        nameDiv.className = "message-username";
        nameDiv.textContent = senderUsername;
        div.appendChild(nameDiv);
    }

    const bubbleDiv = document.createElement("div");
    bubbleDiv.className = "message-bubble";
    bubbleDiv.textContent = text;
    div.appendChild(bubbleDiv);

    if (timestamp) {
        const timeDiv = document.createElement("div");
        timeDiv.className = "message-time";
        timeDiv.textContent = formatTime(timestamp);
        div.appendChild(timeDiv);
    }

    container.appendChild(div);
    container.scrollTop = container.scrollHeight;
}

function formatDateForSeparator(date) {
    return date.toLocaleDateString("fr-FR", {
        weekday: 'long',
        year: 'numeric',
        month: 'long',
        day: 'numeric'
    });
}


// Chargement des conversations
fetch("get_conversations.php")
  .then(res => res.json())
  .then(data => {
    console.log("Conversations reçues:", data);

    if (!Array.isArray(data)) {
      console.error("Erreur : les données ne sont pas un tableau", data);
      return;
    }

    conversationList.innerHTML = ""; // Vider le contenu existant

    data.forEach(conv => {
      const avatarContainer = document.createElement("div");
      avatarContainer.className = "avatar-container";
      avatarContainer.setAttribute("data-userid", conv.id);
      
      // Avatar
      const avatar = document.createElement("div");
      avatar.className = "chat-avatar";
      avatar.style.backgroundImage = `url('${conv.photo || 'Images/profil.svg'}')`;
      
      // Bouton de suppression (apparaît au survol)
      const deleteBtn = document.createElement("div");
      deleteBtn.className = "delete-conversation";
      deleteBtn.innerHTML = "×";
      deleteBtn.title = "Supprimer la conversation";
      
      // Badge de messages non lus
      if (conv.unread_count > 0) {
        const badge = document.createElement("div");
        badge.className = "unread-badge";
        badge.textContent = conv.unread_count;
        avatar.appendChild(badge);
      }
      
      // Assemblage des éléments
      avatarContainer.appendChild(deleteBtn);
      avatarContainer.appendChild(avatar);
      conversationList.appendChild(avatarContainer);
      
      // Événements
      avatar.addEventListener('click', () => openChat(conv.id, conv.username));
      
      deleteBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        deleteConversation(conv.id, avatarContainer);
      });
    });
  })
  .catch(error => {
    console.error("Erreur fetch get_conversations.php:", error);
  });

async function deleteConversation(userId, element) {
    if (!confirm("Supprimer définitivement cette conversation ?")) return;

    try {
        // Animation immédiate
        element.classList.add('removing');
        
        const response = await fetch("delete_conversation.php", {
            method: "POST",
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({ user_id: userId })
        });
        
        const data = await response.json();
        
        if (data.success) {
            // Suppression visuelle après animation
            setTimeout(() => {
                element.remove();
                
                // Si c'était la conversation ouverte, on ferme
                if (currentChatUserId === userId) {
                    closeChat();
                }
                
                updateUnreadCount();
            }, 300);
        } else {
            // Annimation d'erreur
            element.classList.remove('removing');
            alert("Erreur: " + (data.error || "Échec de la suppression"));
        }
    } catch (error) {
        console.error("Erreur:", error);
        element.classList.remove('removing');
        alert("Erreur réseau");
    }
}

function closeChat() {
    document.getElementById('chat-box').classList.add('hidden');
    document.getElementById('chat-notif').classList.remove('hidden');
    currentChatUserId = null;
}

function addNewConversation(convData) {
    const avatarContainer = document.createElement("div");
    avatarContainer.className = "avatar-container";
    avatarContainer.dataset.userid = convData.id;
    
    avatarContainer.innerHTML = `
        <div class="delete-conversation" title="Supprimer">×</div>
        <div class="chat-avatar" style="background-image:url('${convData.photo || 'Images/profil.svg'}')"></div>
    `;
    
    // Insère en haut de la liste
    conversationList.insertBefore(avatarContainer, conversationList.firstChild);
    
    // Gestion des événements
    avatarContainer.querySelector('.chat-avatar').addEventListener('click', () => {
        openChat(convData.id, convData.username);
    });
    
    avatarContainer.querySelector('.delete-conversation').addEventListener('click', (e) => {
        e.stopPropagation();
        deleteConversation(convData.id, avatarContainer);
    });
    
    return avatarContainer;
}

document.getElementById("chat-form").onsubmit = async function(e) {
    e.preventDefault();
    
    const text = document.getElementById("chat-input").value.trim();
    if (text === "") return;

    const csrfToken = document.querySelector('input[name="csrf_token"]').value;
    const now = new Date().toISOString();
    appendMessage(text, true, now);

    try {
        const response = await fetch("ajouter_message.php", {
            method: "POST",
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                receiver_id: currentChatUserId,
                message: text,
                csrf_token: csrfToken
            })
        });
        
        const data = await response.json();
    if (!data.success) {
      console.error("Erreur:", data.error);
      alert("CSRF invalide ou autre erreur !");
    }
        
        if (data.new_conversation) {
            // Si c'est une nouvelle conversation, l'ajouter visuellement
            addNewConversation({
                id: currentChatUserId,
                username: document.getElementById("chat-header").textContent,
                photo: 'Images/profil.svg',
                unread_count: 0
            });
        }
        
        document.getElementById("chat-input").value = "";
    } catch (error) {
        console.error("Erreur envoi message:", error);
    }
};
// Chargement initial des conversations
function loadInitialConversations() {
    fetch("get_conversations.php")
    .then(res => res.json())
    .then(data => {
        console.log("Conversations initiales:", data);
        renderConversations(data);
    })
    .catch(console.error);
}

// Fonction partagée pour le rendu
function renderConversations(conversations) {
    conversationList.innerHTML = "";

    if (!Array.isArray(conversations)) return;

    conversations.forEach(conv => {
        const avatarContainer = document.createElement("div");
        avatarContainer.className = "avatar-container";
        avatarContainer.dataset.userid = conv.id;
        
        avatarContainer.innerHTML = `
            <div class="delete-conversation" title="Supprimer">×</div>
            <div class="chat-avatar" style="background-image:url('${conv.photo || 'Images/profil.svg'}')">
                ${conv.unread_count > 0 ? `<div class="unread-badge">${conv.unread_count}</div>` : ''}
            </div>
        `;
        
        conversationList.appendChild(avatarContainer);

        // Gestion des événements
        avatarContainer.querySelector('.chat-avatar').addEventListener('click', () => {
            openChat(conv.id, conv.username);
        });
        
        avatarContainer.querySelector('.delete-conversation').addEventListener('click', (e) => {
            e.stopPropagation();
            deleteConversation(conv.id, avatarContainer);
        });
    });
}
  

// Si lien contient ?openChat=xx
const params = new URLSearchParams(window.location.search);
if (params.has("openChat")) {
    const receiverId = params.get("openChat");

    openChat(receiverId); // openChat va lui-même faire le fetch
    document.getElementById("chat-box").classList.remove("hidden");
    document.getElementById("chat-notif").classList.add("hidden");
}

async function updateUnreadCount() {
    try {
        const response = await fetch('get_unread_count.php');
        const data = await response.json();
        
        const badge = document.getElementById('unread-count');
        if (data.unread > 0) {
            badge.textContent = data.unread;
            badge.style.display = 'inline';
        } else {
            badge.textContent = '';
            badge.style.display = 'none';
        }
    } catch (error) {
        console.error('Erreur:', error);
    }
}

chatNotif.addEventListener('click', () => {
    chatBox.classList.remove('hidden');
    chatNotif.classList.add('hidden');
    loadInitialConversations(); //  Recharge les conversations à chaque ouverture
});


// Polling pour vérifier les nouveaux messages
function startMessagePolling() {
    setInterval(async () => {
        if (!currentChatUserId) {
            // Si aucune conversation ouverte, vérifier les nouveaux messages
            await updateUnreadCount();
            
            // Recharger la liste des conversations pour les badges
            fetch("get_conversations.php")
                .then(res => res.json())
                .then(renderConversations);
        }
    }, 1000); // Toutes les secondes
}

// Démarrer au chargement
document.addEventListener("DOMContentLoaded", startMessagePolling);

    </script>

    <script>
document.addEventListener("DOMContentLoaded", () => {
    const chatNotif = document.getElementById('chat-notif');
    const chatBox = document.getElementById('chat-box');
    const closeBtnMess = document.getElementById('closebtnMess');

    function toggleChat(open = true) {
        if (open) {
            chatBox.classList.remove('hidden');

            // Appliquer le mode plein écran si largeur <= 500px
            if (window.innerWidth <= 500) {
                chatBox.classList.add('chat-box-fullscreen');
            } else {
                chatBox.classList.remove('chat-box-fullscreen');
            }

            chatNotif.classList.add('hidden');
        } else {
            chatBox.classList.add('hidden');
            chatBox.classList.remove('chat-box-fullscreen');
            chatNotif.classList.remove('hidden');
        }
    }

    chatNotif.addEventListener('click', () => {
        toggleChat(true);
    });

    closeBtnMess.addEventListener('click', () => {
        toggleChat(false);
    });

    // Adapter dynamiquement si redimensionnement
    window.addEventListener('resize', () => {
        if (!chatBox.classList.contains('hidden')) {
            if (window.innerWidth <= 500) {
                chatBox.classList.add('chat-box-fullscreen');
            } else {
                chatBox.classList.remove('chat-box-fullscreen');
            }
        }
    });
});
</script>
<script>
function openChatWithAnimation(userId, username) {
    // Ouvrir le chat avec l'utilisateur spécifié
    openChat(userId, username);
    
    // Appliquer l'animation comme pour la bulle
    const chatBox = document.getElementById('chat-box');
    chatBox.classList.remove('hidden');
    
    // Appliquer l'animation en fonction de la largeur d'écran
    if (window.innerWidth <= 500) {
        chatBox.classList.add('chat-box-fullscreen');
    }
    
    document.getElementById('chat-notif').classList.add('hidden');
}
</script>
<script>
    function ajusterChatAuFooter() {
  const chat = document.getElementById('chat-widget');
  const footer = document.querySelector('footer'); // adapte si ton footer a une autre balise ou id/class
  
  if (!footer || !chat) return;

    if (window.innerWidth <= 645) {
    chat.style.bottom = '20px'; // Position par défaut
    return;
  }

  const footerRect = footer.getBoundingClientRect();
  const viewportHeight = window.innerHeight;

  // Si le footer est visible dans la fenêtre (en bas)
  if (footerRect.top < viewportHeight) {
    // Distance entre le bas de la fenêtre et le haut du footer
    const distanceFooter = viewportHeight - footerRect.top;
    // On met le bottom du chat au moins à cette distance + marge 10px
    chat.style.bottom = (distanceFooter + 10) + 'px';
  } else {
    // Sinon on colle le chat à 20px du bas comme d'hab
    chat.style.bottom = '20px';
  }
}

// On lance à chaque scroll et resize
window.addEventListener('scroll', ajusterChatAuFooter);
window.addEventListener('resize', ajusterChatAuFooter);

// Au chargement
window.addEventListener('load', ajusterChatAuFooter);

</script>

</body>
</html>