/**
 * Componentes reutilizables
 */

// Toggle de tema
function createThemeToggle() {
  return `
    <button 
      id="themeToggle" 
      class="theme-toggle p-2 rounded-lg bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-900 dark:text-gray-100 transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-primary"
      aria-label="Cambiar tema"
    >
      <span class="theme-icon"></span>
    </button>
  `;
}

// Navbar responsive
function initMobileMenu() {
  const menuButton = document.getElementById('mobileMenuButton');
  const menu = document.getElementById('mobileMenu');
  
  if (menuButton && menu) {
    menuButton.addEventListener('click', () => {
      menu.classList.toggle('hidden');
    });
  }
}

// Inicializar componentes cuando el DOM esté listo
document.addEventListener('DOMContentLoaded', () => {
  initMobileMenu();
  
  // Agregar listener al toggle de tema
  const themeToggle = document.getElementById('themeToggle');
  if (themeToggle) {
    themeToggle.addEventListener('click', () => {
      if (window.themeManager) {
        window.themeManager.toggleTheme();
      }
    });
  }
});

