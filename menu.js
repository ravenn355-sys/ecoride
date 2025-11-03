// Gestion du menu de navigation et de la sidebar

let sideBar = document.getElementById("mySidebar");
let main1 = document.getElementById("main");
let buttonAside = document.getElementById("buttonAside");
let pop = document.getElementById("pop");
let closebtn = document.getElementById("closebtn");

// Ouverture de la sidebar
buttonAside.addEventListener('click', () => {
  sideBar.style.width = "250px";
}) 

// Fermeture de la sidebar
const closeSidebar = () => {
  sideBar.style.width = "0";
}
  
pop.addEventListener('click', closeSidebar);
closebtn.addEventListener('click', closeSidebar);

// Gestion du menu déroulant principal
let menu = document.getElementById("InsideNav");
let Nav = document.getElementById("Nav");
let FlecheDown = document.getElementById("ImageIcon");
let header = document.querySelector("header");

// Ouverture/fermeture du menu déroulant
Nav.addEventListener('click', () => {
  let Display = window.getComputedStyle(menu);

  if (Display.visibility === "hidden") {
    menu.style.visibility = "visible";
    menu.style.opacity = "1";
    menu.style.pointerEvents = "auto";
    header.style.zIndex = "3";
    FlecheDown.src = "Images/flecheMenuBas.svg";
  } else {
    menu.style.visibility = "hidden";
    menu.style.opacity = "0";
    menu.style.pointerEvents = "none";
    header.style.zIndex = "1";
    FlecheDown.src = "Images/flecheMenu.svg";
  }
});

// Initialisation de l'état du menu au chargement
document.addEventListener("DOMContentLoaded", () => {
  let Display = window.getComputedStyle(menu);

  if (Display.visibility === "hidden") {
    header.style.zIndex = "1";
    FlecheDown.src = "Images/flecheMenu.svg";
  } else {
    header.style.zIndex = "3";
    FlecheDown.src = "Images/flecheMenuBas.svg";
  }
});