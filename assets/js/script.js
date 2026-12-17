
const menuToggle = document.getElementById("menuToggle");
const navLinks = document.querySelector(".nav-links");
const navButtons = document.querySelector(".nav-buttons");

menuToggle.addEventListener("click", function () {
    navLinks.classList.toggle("show");
    navButtons.classList.toggle("show");

    const icon = menuToggle.querySelector("i");

    icon.classList.toggle("fa-bars");
    icon.classList.toggle("fa-xmark");
});
