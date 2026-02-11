<?php
require_once 'includes/config.php';
require_once 'includes/database.php';
require_once 'includes/functions.php';

$page_title = "Contact Us";
require_once 'includes/header.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = $_POST['name'];
    $email = $_POST['email'];
    $message = $_POST['message'];
    
    // Here you can handle the contact form submission
    // For example, send an email or save to database
    
    $success = true; // Assume it's successful for now
}
?>

<div class="container">
    <h1 class="mb-4">Contact Us</h1>
    
    <div class="row">
        <div class="col-md-8">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Send us a message</h5>
                    
                    <?php if (isset($success) && $success): ?>
                        <div class="alert alert-success">Thank you for your message. We'll get back to you soon!</div>
                    <?php endif; ?>
                    
                    <form method="POST" action="">
                        <div class="mb-3">
                            <label for="name" class="form-label">Your Name</label>
                            <input type="text" class="form-control" id="name" name="name" required>
                        </div>
                        <div class="mb-3">
                            <label for="email" class="form-label">Email Address</label>
                            <input type="email" class="form-control" id="email" name="email" required>
                        </div>
                        <div class="mb-3">
                            <label for="message" class="form-label">Message</label>
                            <textarea class="form-control" id="message" name="message" rows="5" required></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">Send Message</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Contact Information</h5>
                    <p><i class="fas fa-map-marker-alt me-2"></i> 123 Main Street, City, Country</p>
                    <p><i class="fas fa-phone me-2"></i> +1 (123) 456-7890</p>
                    <p><i class="fas fa-envelope me-2"></i> <?php echo ADMIN_EMAIL; ?></p>
                    <p><i class="fas fa-clock me-2"></i> Monday - Friday: 9am to 6pm</p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>