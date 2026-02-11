<?php
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions_v2.php';

$product_id = $_GET['id'] ?? 0;
if (!$product_id) {
    header('Location: index.php');
    exit();
}

$ecommerce = new Ecommerce();
$product = $ecommerce->getProductDetails($product_id);

if (!$product || !$product['is_active']) {
    header('Location: index.php');
    exit();
}

$page_title = $product['name'];
require_once '../includes/header.php';

// Handle add to cart
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_to_cart'])) {
    $quantity = $_POST['quantity'] ?? 1;
    $variant_id = $_POST['variant_id'] ?? null;
    $attributes = $_POST['attributes'] ?? [];
    
    $result = $ecommerce->addToCart($product_id, $quantity, $variant_id, $attributes);
    
    if ($result['success']) {
        $_SESSION['success'] = "Product added to cart!";
        header("Location: view.php?id=$product_id");
        exit();
    } else {
        $_SESSION['error'] = $result['error'];
    }
}
?>

<div class="container py-5">
    <?php echo getBreadcrumbs($product['category_id'], $product['name']); ?>
    
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <div class="row">
        <!-- Product Images -->
        <div class="col-lg-6">
            <div class="product-images">
                <!-- Main Image -->
                <div class="main-image mb-3">
                    <?php if (!empty($product['images'])): 
                        $main_image = null;
                        $other_images = [];
                        while($img = $product['images']->fetch_assoc()) {
                            if ($img['is_main']) {
                                $main_image = $img;
                            } else {
                                $other_images[] = $img;
                            }
                        }
                        // Reset pointer
                        $product['images']->data_seek(0);
                    ?>
                        <img src="<?php echo $main_image ? htmlspecialchars($main_image['image_url']) : 'https://via.placeholder.com/600x600'; ?>" 
                             class="img-fluid rounded" id="mainProductImage" alt="<?php echo htmlspecialchars($product['name']); ?>">
                    <?php else: ?>
                        <img src="https://via.placeholder.com/600x600" class="img-fluid rounded" id="mainProductImage" 
                             alt="<?php echo htmlspecialchars($product['name']); ?>">
                    <?php endif; ?>
                </div>
                
                <!-- Thumbnail Images -->
                <div class="thumbnail-images">
                    <div class="row g-2">
                        <?php if (!empty($product['images'])): 
                            $count = 0;
                            while($img = $product['images']->fetch_assoc()):
                                if ($count >= 5) break;
                        ?>
                        <div class="col-3">
                            <img src="<?php echo htmlspecialchars($img['image_url']); ?>" 
                                 class="img-fluid rounded thumbnail" 
                                 data-image="<?php echo htmlspecialchars($img['image_url']); ?>"
                                 alt="<?php echo htmlspecialchars($img['alt_text'] ?? $product['name']); ?>"
                                 style="cursor: pointer; height: 100px; object-fit: cover;">
                        </div>
                        <?php 
                                $count++;
                            endwhile; 
                        endif; 
                        ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Product Info -->
        <div class="col-lg-6">
            <div class="product-info">
                <!-- Breadcrumb and Navigation -->
                <nav aria-label="breadcrumb" class="mb-3">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item">
                            <a href="/products/?category=<?php echo $product['category_id']; ?>">
                                <?php echo htmlspecialchars($product['category_name']); ?>
                            </a>
                        </li>
                        <?php if ($product['brand_name']): ?>
                        <li class="breadcrumb-item">
                            <a href="/products/?brand=<?php echo $product['brand_id']; ?>">
                                <?php echo htmlspecialchars($product['brand_name']); ?>
                            </a>
                        </li>
                        <?php endif; ?>
                    </ol>
                </nav>
                
                <!-- Product Title -->
                <h1 class="product-title mb-3"><?php echo htmlspecialchars($product['name']); ?></h1>
                
                <!-- Rating -->
                <div class="product-rating mb-3">
                    <div class="stars mb-1">
                        <?php echo getProductRatingStars($product['rating']); ?>
                        <span class="ms-2">(<?php echo $product['review_count']; ?> reviews)</span>
                    </div>
                    <div class="sku text-muted small">SKU: <?php echo $product['sku']; ?></div>
                </div>
                
                <!-- Price -->
                <div class="product-price mb-4">
                    <?php if ($product['is_on_sale'] && $product['sale_price'] > 0): ?>
                        <h2 class="text-danger">$<?php echo number_format($product['sale_price'], 2); ?></h2>
                        <h4 class="text-muted text-decoration-line-through">$<?php echo number_format($product['price'], 2); ?></h4>
                        <span class="badge bg-danger">Save <?php echo number_format(100 - ($product['sale_price'] / $product['price'] * 100), 0); ?>%</span>
                    <?php else: ?>
                        <h2>$<?php echo number_format($product['price'], 2); ?></h2>
                        <?php if ($product['compare_price'] > $product['price']): ?>
                            <h4 class="text-muted text-decoration-line-through">$<?php echo number_format($product['compare_price'], 2); ?></h4>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                
                <!-- Stock Status -->
                <div class="stock-status mb-4">
                    <?php if ($product['stock_quantity'] > 0): ?>
                        <?php if ($product['stock_quantity'] <= $product['low_stock_threshold']): ?>
                            <span class="badge bg-warning">Only <?php echo $product['stock_quantity']; ?> left in stock!</span>
                        <?php else: ?>
                            <span class="badge bg-success">In Stock</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="badge bg-danger">Out of Stock</span>
                    <?php endif; ?>
                </div>
                
                <!-- Variants -->
                <form method="POST" action="" class="product-form">
                    <?php if (!empty($product['attributes'])): 
                        while($attr = $product['attributes']->fetch_assoc()):
                    ?>
                    <div class="mb-3">
                        <label class="form-label"><?php echo htmlspecialchars($attr['name']); ?>:</label>
                        <div class="attribute-options">
                            <?php 
                            // Group values by attribute
                            $stmt = $conn->prepare("SELECT value FROM product_attribute_values 
                                                   WHERE product_id = ? AND attribute_id = ?");
                            $stmt->bind_param("ii", $product_id, $attr['id']);
                            $stmt->execute();
                            $values = $stmt->get_result();
                            
                            while($value = $values->fetch_assoc()):
                                $is_color = $attr['type'] == 'color';
                            ?>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" 
                                       name="attributes[<?php echo $attr['id']; ?>]" 
                                       id="attr_<?php echo $attr['id']; ?>_<?php echo $value['id']; ?>"
                                       value="<?php echo htmlspecialchars($value['value']); ?>"
                                       required>
                                <label class="form-check-label <?php echo $is_color ? 'color-swatch' : ''; ?>"
                                       for="attr_<?php echo $attr['id']; ?>_<?php echo $value['id']; ?>"
                                       <?php if ($is_color): ?>
                                       style="background-color: <?php echo htmlspecialchars($value['value']); ?>; width: 30px; height: 30px; border-radius: 50%;"
                                       <?php endif; ?>
                                       title="<?php echo htmlspecialchars($value['value']); ?>">
                                    <?php if (!$is_color): ?>
                                        <?php echo htmlspecialchars($value['value']); ?>
                                    <?php endif; ?>
                                </label>
                            </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                    <?php endwhile; endif; ?>
                    
                    <!-- Quantity -->
                    <div class="row mb-4">
                        <div class="col-md-4">
                            <label class="form-label">Quantity:</label>
                            <div class="input-group">
                                <button type="button" class="btn btn-outline-secondary" onclick="decreaseQuantity()">-</button>
                                <input type="number" class="form-control text-center" name="quantity" 
                                       id="quantity" value="1" min="1" max="<?php echo min($product['stock_quantity'], $product['max_order_quantity'] ?? 10); ?>">
                                <button type="button" class="btn btn-outline-secondary" onclick="increaseQuantity()">+</button>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Buttons -->
                    <div class="product-buttons mb-4">
                        <?php if ($product['stock_quantity'] > 0): ?>
                            <button type="submit" name="add_to_cart" class="btn btn-primary btn-lg me-3">
                                <i class="fas fa-cart-plus"></i> Add to Cart
                            </button>
                            <button type="button" class="btn btn-outline-primary btn-lg" onclick="buyNow()">
                                <i class="fas fa-bolt"></i> Buy Now
                            </button>
                        <?php else: ?>
                            <button type="button" class="btn btn-secondary btn-lg" disabled>
                                <i class="fas fa-bell"></i> Notify When Available
                            </button>
                        <?php endif; ?>
                        
                        <button type="button" class="btn btn-outline-secondary" onclick="addToWishlist(<?php echo $product_id; ?>)" 
                                title="Add to Wishlist">
                            <i class="far fa-heart"></i>
                        </button>
                    </div>
                </form>
                
                <!-- Highlights -->
                <div class="product-highlights mb-4">
                    <h5>Product Highlights</h5>
                    <ul class="list-unstyled">
                        <?php if ($product['is_featured']): ?>
                        <li><i class="fas fa-star text-warning me-2"></i> Featured Product</li>
                        <?php endif; ?>
                        <?php if ($product['is_new']): ?>
                        <li><i class="fas fa-certificate text-primary me-2"></i> New Arrival</li>
                        <?php endif; ?>
                        <?php if ($product['is_bestseller']): ?>
                        <li><i class="fas fa-trophy text-success me-2"></i> Bestseller</li>
                        <?php endif; ?>
                        <?php if ($product['is_on_sale']): ?>
                        <li><i class="fas fa-percent text-danger me-2"></i> On Sale</li>
                        <?php endif; ?>
                    </ul>
                </div>
                
                <!-- Social Share -->
                <div class="social-share mb-4">
                    <span class="me-2">Share:</span>
                    <a href="#" class="btn btn-outline-secondary btn-sm me-1" title="Share on Facebook">
                        <i class="fab fa-facebook-f"></i>
                    </a>
                    <a href="#" class="btn btn-outline-secondary btn-sm me-1" title="Share on Twitter">
                        <i class="fab fa-twitter"></i>
                    </a>
                    <a href="#" class="btn btn-outline-secondary btn-sm me-1" title="Share on Pinterest">
                        <i class="fab fa-pinterest-p"></i>
                    </a>
                    <a href="#" class="btn btn-outline-secondary btn-sm" title="Share via Email">
                        <i class="fas fa-envelope"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Product Tabs -->
    <div class="row mt-5">
        <div class="col-12">
            <ul class="nav nav-tabs" id="productTab" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="description-tab" data-bs-toggle="tab" 
                            data-bs-target="#description" type="button" role="tab">
                        Description
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="specs-tab" data-bs-toggle="tab" 
                            data-bs-target="#specs" type="button" role="tab">
                        Specifications
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="reviews-tab" data-bs-toggle="tab" 
                            data-bs-target="#reviews" type="button" role="tab">
                        Reviews (<?php echo $product['review_count']; ?>)
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="shipping-tab" data-bs-toggle="tab" 
                            data-bs-target="#shipping" type="button" role="tab">
                        Shipping & Returns
                    </button>
                </li>
            </ul>
            
            <div class="tab-content p-4 border border-top-0 rounded-bottom" id="productTabContent">
                <!-- Description -->
                <div class="tab-pane fade show active" id="description" role="tabpanel">
                    <div class="product-description">
                        <?php echo nl2br(htmlspecialchars($product['long_description'])); ?>
                    </div>
                </div>
                
                <!-- Specifications -->
                <div class="tab-pane fade" id="specs" role="tabpanel">
                    <table class="table table-striped">
                        <tbody>
                            <tr>
                                <th width="200">SKU</th>
                                <td><?php echo $product['sku']; ?></td>
                            </tr>
                            <tr>
                                <th>Category</th>
                                <td><?php echo htmlspecialchars($product['category_name']); ?></td>
                            </tr>
                            <?php if ($product['brand_name']): ?>
                            <tr>
                                <th>Brand</th>
                                <td><?php echo htmlspecialchars($product['brand_name']); ?></td>
                            </tr>
                            <?php endif; ?>
                            <?php if ($product['weight']): ?>
                            <tr>
                                <th>Weight</th>
                                <td><?php echo $product['weight']; ?> kg</td>
                            </tr>
                            <?php endif; ?>
                            <?php if ($product['dimensions']): ?>
                            <tr>
                                <th>Dimensions</th>
                                <td><?php echo $product['dimensions']; ?></td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Reviews -->
                <div class="tab-pane fade" id="reviews" role="tabpanel">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="card text-center p-4">
                                <h3 class="display-4"><?php echo number_format($product['rating'], 1); ?></h3>
                                <div class="stars mb-3">
                                    <?php echo getProductRatingStars($product['rating']); ?>
                                </div>
                                <p class="text-muted">Based on <?php echo $product['review_count']; ?> reviews</p>
                                <?php if (isLoggedIn()): ?>
                                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#reviewModal">
                                        Write a Review
                                    </button>
                                <?php else: ?>
                                    <a href="/account/login.php?redirect=<?php echo urlencode($_SERVER['REQUEST_URI']); ?>" 
                                       class="btn btn-outline-primary">
                                        Login to Review
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-8">
                            <div class="reviews-list">
                                <?php if ($product['reviews'] && $product['reviews']->num_rows > 0): ?>
                                    <?php while($review = $product['reviews']->fetch_assoc()): ?>
                                    <div class="review-item mb-4 pb-4 border-bottom">
                                        <div class="d-flex justify-content-between mb-2">
                                            <div>
                                                <strong><?php echo htmlspecialchars($review['username'] ?: $review['guest_name']); ?></strong>
                                                <div class="stars small">
                                                    <?php echo getProductRatingStars($review['rating']); ?>
                                                </div>
                                            </div>
                                            <small class="text-muted"><?php echo date('M d, Y', strtotime($review['created_at'])); ?></small>
                                        </div>
                                        <?php if ($review['title']): ?>
                                        <h6 class="mb-2"><?php echo htmlspecialchars($review['title']); ?></h6>
                                        <?php endif; ?>
                                        <p class="mb-2"><?php echo nl2br(htmlspecialchars($review['comment'])); ?></p>
                                        <?php if ($review['admin_reply']): ?>
                                        <div class="admin-reply p-3 bg-light rounded">
                                            <strong class="text-primary">Admin Response:</strong>
                                            <p class="mb-0"><?php echo nl2br(htmlspecialchars($review['admin_reply'])); ?></p>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <p class="text-muted text-center py-4">No reviews yet. Be the first to review this product!</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Shipping & Returns -->
                <div class="tab-pane fade" id="shipping" role="tabpanel">
                    <div class="row">
                        <div class="col-md-6">
                            <h5>Shipping Information</h5>
                            <ul>
                                <li>Free shipping on orders over $50</li>
                                <li>Standard shipping: 3-5 business days</li>
                                <li>Express shipping: 1-2 business days</li>
                                <li>International shipping available</li>
                            </ul>
                        </div>
                        <div class="col-md-6">
                            <h5>Return Policy</h5>
                            <ul>
                                <li>30-day return policy</li>
                                <li>Items must be in original condition</li>
                                <li>Free returns for defective items</li>
                                <li>Refund processed within 5-7 business days</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Related Products -->
    <?php if (!empty($product['related']) && $product['related']->num_rows > 0): ?>
    <div class="row mt-5">
        <div class="col-12">
            <h3 class="mb-4">Related Products</h3>
            <div class="row">
                <?php while($related = $product['related']->fetch_assoc()): ?>
                <div class="col-lg-3 col-md-4 col-sm-6 mb-4">
                    <div class="card h-100">
                        <img src="<?php echo $related['image'] ?: 'https://via.placeholder.com/300x200'; ?>" 
                             class="card-img-top" alt="<?php echo htmlspecialchars($related['name']); ?>">
                        <div class="card-body">
                            <h5 class="card-title"><?php echo htmlspecialchars($related['name']); ?></h5>
                            <p class="card-text">$<?php echo number_format($related['price'], 2); ?></p>
                        </div>
                        <div class="card-footer">
                            <a href="view.php?id=<?php echo $related['id']; ?>" class="btn btn-sm btn-primary">View Details</a>
                            <button class="btn btn-sm btn-outline-primary add-to-cart" data-id="<?php echo $related['id']; ?>">
                                <i class="fas fa-cart-plus"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Review Modal -->
<div class="modal fade" id="reviewModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Write a Review</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="/account/add_review.php">
                <div class="modal-body">
                    <input type="hidden" name="product_id" value="<?php echo $product_id; ?>">
                    <div class="mb-3">
                        <label class="form-label">Rating</label>
                        <div class="rating-stars">
                            <?php for($i = 1; $i <= 5; $i++): ?>
                            <i class="far fa-star star-rating" data-rating="<?php echo $i; ?>"></i>
                            <?php endfor; ?>
                            <input type="hidden" name="rating" id="ratingValue" value="5">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Title</label>
                        <input type="text" class="form-control" name="title" placeholder="Summarize your experience">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Review</label>
                        <textarea class="form-control" name="comment" rows="4" 
                                  placeholder="Share your experience with this product"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Submit Review</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Thumbnail image click
document.querySelectorAll('.thumbnail').forEach(thumb => {
    thumb.addEventListener('click', function() {
        document.getElementById('mainProductImage').src = this.dataset.image;
    });
});

// Quantity controls
function increaseQuantity() {
    const input = document.getElementById('quantity');
    const max = parseInt(input.max);
    if (parseInt(input.value) < max) {
        input.value = parseInt(input.value) + 1;
    }
}

function decreaseQuantity() {
    const input = document.getElementById('quantity');
    if (parseInt(input.value) > 1) {
        input.value = parseInt(input.value) - 1;
    }
}

// Buy Now function
function buyNow() {
    document.querySelector('.product-form').submit();
}

// Star rating in modal
document.querySelectorAll('.star-rating').forEach(star => {
    star.addEventListener('click', function() {
        const rating = parseInt(this.dataset.rating);
        document.getElementById('ratingValue').value = rating;
        
        // Update star display
        document.querySelectorAll('.star-rating').forEach((s, index) => {
            if (index < rating) {
                s.classList.remove('far');
                s.classList.add('fas', 'text-warning');
            } else {
                s.classList.remove('fas', 'text-warning');
                s.classList.add('far');
            }
        });
    });
});

// Add to wishlist
function addToWishlist(productId) {
    fetch('/account/add_to_wishlist.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `product_id=${productId}`
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Added to wishlist!');
        } else {
            alert('Please login to add to wishlist');
            window.location.href = '/account/login.php?redirect=' + encodeURIComponent(window.location.href);
        }
    });
}
</script>

<style>
.thumbnail:hover {
    opacity: 0.7;
    cursor: pointer;
}
.star-rating {
    cursor: pointer;
    font-size: 1.5rem;
}
.color-swatch {
    display: inline-block;
    width: 30px;
    height: 30px;
    border-radius: 50%;
    border: 2px solid #ddd;
    cursor: pointer;
}
.color-swatch:hover {
    border-color: #666;
}
</style>

<?php require_once '../includes/footer.php'; ?>