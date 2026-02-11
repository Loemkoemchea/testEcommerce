<?php
http_response_code(404);
$page_title = "Page Not Found";
require_once 'includes/header.php';
?>

<div class="container text-center py-5">
    <h1 class="display-1 text-muted">404</h1>
    <h2 class="mb-4">Page Not Found</h2>
    <p class="lead mb-5">The page you are looking for does not exist or has been moved.</p>
    <a href="index.php" class="btn btn-primary btn-lg">Go to Homepage</a>
</div>

<?php require_once 'includes/footer.php'; ?>