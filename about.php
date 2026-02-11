<?php
require_once 'includes/config.php';
require_once 'includes/database.php';
require_once 'includes/functions.php';

$page_title = "About Us";
require_once 'includes/header.php';
?>

<div class="container">
    <h1 class="mb-4">About Us</h1>
    
    <div class="row">
        <div class="col-md-6">
            <h2>Our Story</h2>
            <p>Welcome to <?php echo SITE_NAME; ?>, your number one source for all things. We're dedicated to providing you the very best of products, with an emphasis on quality, customer service, and uniqueness.</p>
            <p>Founded in 2024, <?php echo SITE_NAME; ?> has come a long way from its beginnings. When we first started out, our passion for providing the best products drove us to start our own business.</p>
            <p>We hope you enjoy our products as much as we enjoy offering them to you. If you have any questions or comments, please don't hesitate to contact us.</p>
        </div>
        <div class="col-md-6">
            <img src="https://via.placeholder.com/500x300" class="img-fluid rounded" alt="About Us">
        </div>
    </div>
    
    <div class="row mt-5">
        <div class="col-md-4">
            <div class="card text-center">
                <div class="card-body">
                    <i class="fas fa-shipping-fast fa-3x text-primary mb-3"></i>
                    <h5 class="card-title">Fast Shipping</h5>
                    <p class="card-text">We deliver your products quickly and safely to your doorstep.</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card text-center">
                <div class="card-body">
                    <i class="fas fa-headset fa-3x text-primary mb-3"></i>
                    <h5 class="card-title">24/7 Support</h5>
                    <p class="card-text">Our customer support team is available round the clock to assist you.</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card text-center">
                <div class="card-body">
                    <i class="fas fa-shield-alt fa-3x text-primary mb-3"></i>
                    <h5 class="card-title">Secure Payment</h5>
                    <p class="card-text">Your payments are safe and secure with our encrypted payment system.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>