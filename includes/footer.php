<?php
/**
 * ============================================================
 * VendoLink — Auth Page Shared Footer
 * ============================================================
 *
 * Closes the HTML opened in includes/header.php.
 * Loads Bootstrap JS and VendoLink app.js.
 *
 * @package VendoLink
 * @version 1.0
 */
?>
    <!-- Bootstrap 5 Bundle (includes Popper) -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- VendoLink App JS -->
    <script src="<?= ASSETS_URL ?>/js/app.js?v=<?= e((string) filemtime(ROOT_PATH . '/assets/js/app.js')) ?>"></script>
</body>
</html>
