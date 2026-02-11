<?php
require_once 'includes/config.php';
require_once 'includes/database.php';
require_once 'includes/functions.php';

$page_title = "Home";
require_once 'includes/header.php';

// Get featured products
$featured_products = getProducts(6);
$categories_result = $conn->query("SELECT * FROM categories LIMIT 4");
?>

<!-- Hero Section -->
<section class="hero bg-primary text-white py-5 mb-5">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-md-6">
                <h1 class="display-4">Welcome to <?php echo SITE_NAME; ?></h1>
                <p class="lead">Discover amazing products at great prices. Shop now and get free shipping on orders over $50!</p>
                <a href="products/" class="btn btn-light btn-lg">Shop Now</a>
            </div>
            <div class="col-md-6">
                <img src="https://via.placeholder.com/600x400" alt="Hero Image" class="img-fluid rounded">
            </div>
        </div>
    </div>
</section>

<!-- Featured Products -->
<section class="featured-products mb-5">
    <div class="container">
        <h2 class="text-center mb-4">Featured Products</h2>
        <div class="row">
            <?php while($product = $featured_products->fetch_assoc()): ?>
            <div class="col-md-4 mb-4">
                <div class="card h-100">
                    <img src="<?php echo $product['image_url'] ?: 'https://via.placeholder.com/300x200'; ?>" 
                         class="card-img-top" alt="<?php echo htmlspecialchars($product['name']); ?>">
                    <div class="card-body">
                        <h5 class="card-title"><?php echo htmlspecialchars($product['name']); ?></h5>
                        <p class="card-text"><?php echo formatPrice($product['price']); ?></p>
                        <p class="card-text"><small class="text-muted"><?php echo $product['category_name']; ?></small></p>
                        <a href="products/view.php?id=<?php echo $product['id']; ?>" class="btn btn-primary">View Details</a>
                        <button class="btn btn-outline-primary add-to-cart" data-id="<?php echo $product['id']; ?>">
                            <i class="fas fa-cart-plus"></i> Add to Cart
                        </button>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
        </div>
    </div>
</section>

<!-- Categories -->
<section class="categories mb-5">
    <div class="container">
        <h2 class="text-center mb-4">Shop by Category</h2>
        <div class="row">
            <?php while($category = $categories_result->fetch_assoc()): ?>
            <div class="col-md-3 mb-4">
                <div class="card text-center">
                    <div class="card-body">
                        <h5 class="card-title"><?php echo htmlspecialchars($category['name']); ?></h5>
                        <p class="card-text"><?php echo substr($category['description'], 0, 100); ?>...</p>
                        <a href="products/?category=<?php echo $category['id']; ?>" class="btn btn-outline-primary">
                            Browse Products
                        </a>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
        </div>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>