<?php
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions_v2.php';

requireAdmin();

$page_title = "Add New Product";
$ecommerce = new Ecommerce();

// Get categories and brands for dropdowns
$categories = $conn->query("SELECT * FROM categories WHERE is_active = TRUE ORDER BY name");
$brands = $conn->query("SELECT * FROM brands ORDER BY name");

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $data = [
        'sku' => $_POST['sku'],
        'name' => $_POST['name'],
        'short_description' => $_POST['short_description'],
        'long_description' => $_POST['long_description'],
        'price' => $_POST['price'],
        'compare_price' => $_POST['compare_price'] ?: null,
        'cost_price' => $_POST['cost_price'] ?: null,
        'category_id' => $_POST['category_id'],
        'brand_id' => $_POST['brand_id'] ?: null,
        'stock_quantity' => $_POST['stock_quantity'],
        'low_stock_threshold' => $_POST['low_stock_threshold'],
        'weight' => $_POST['weight'] ?: null,
        'dimensions' => $_POST['dimensions'] ?: null,
        'is_featured' => isset($_POST['is_featured']) ? 1 : 0,
        'is_new' => isset($_POST['is_new']) ? 1 : 0,
        'is_bestseller' => isset($_POST['is_bestseller']) ? 1 : 0,
        'is_on_sale' => isset($_POST['is_on_sale']) ? 1 : 0,
        'sale_price' => $_POST['sale_price'] ?: null,
        'sale_start_date' => $_POST['sale_start_date'] ?: null,
        'sale_end_date' => $_POST['sale_end_date'] ?: null,
        'tax_class' => $_POST['tax_class'],
        'meta_title' => $_POST['meta_title'],
        'meta_description' => $_POST['meta_description'],
        'meta_keywords' => $_POST['meta_keywords'],
        'is_active' => isset($_POST['is_active']) ? 1 : 0
    ];
    
    // Generate slug
    $slug = $ecommerce->generateSlug($data['name']);
    
    // Check if SKU exists
    $check_stmt = $conn->prepare("SELECT id FROM products WHERE sku = ?");
    $check_stmt->bind_param("s", $data['sku']);
    $check_stmt->execute();
    if ($check_stmt->get_result()->num_rows > 0) {
        $_SESSION['error'] = "SKU already exists";
    } else {
        // Insert product
        $sql = "INSERT INTO products (sku, name, slug, short_description, long_description, price, 
                compare_price, cost_price, category_id, brand_id, stock_quantity, low_stock_threshold,
                weight, dimensions, is_featured, is_new, is_bestseller, is_on_sale, sale_price,
                sale_start_date, sale_end_date, tax_class, meta_title, meta_description, meta_keywords, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sssssdddiissddiiiiisssssi",
            $data['sku'],
            $data['name'],
            $slug,
            $data['short_description'],
            $data['long_description'],
            $data['price'],
            $data['compare_price'],
            $data['cost_price'],
            $data['category_id'],
            $data['brand_id'],
            $data['stock_quantity'],
            $data['low_stock_threshold'],
            $data['weight'],
            $data['dimensions'],
            $data['is_featured'],
            $data['is_new'],
            $data['is_bestseller'],
            $data['is_on_sale'],
            $data['sale_price'],
            $data['sale_start_date'],
            $data['sale_end_date'],
            $data['tax_class'],
            $data['meta_title'],
            $data['meta_description'],
            $data['meta_keywords'],
            $data['is_active']
        );
        
        if ($stmt->execute()) {
            $product_id = $stmt->insert_id;
            
            // Handle image uploads
            $this->handleImageUploads($product_id);
            
            // Handle attributes
            $this->handleAttributes($product_id);
            
            $_SESSION['success'] = "Product added successfully";
            header("Location: product_edit.php?id=$product_id");
            exit();
        } else {
            $_SESSION['error'] = "Failed to add product: " . $conn->error;
        }
    }
}

include 'includes/admin_header.php';
?>

<div class="container-fluid px-4">
    <h1 class="mt-4">Add New Product</h1>
    <ol class="breadcrumb mb-4">
        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="products.php">Products</a></li>
        <li class="breadcrumb-item active">Add New</li>
    </ol>
    
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <form method="POST" action="" enctype="multipart/form-data" id="productForm">
        <div class="row">
            <!-- Left Column - Basic Info -->
            <div class="col-lg-8">
                <div class="card mb-4">
                    <div class="card-header">
                        <i class="fas fa-info-circle me-1"></i>
                        Basic Information
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="name" class="form-label">Product Name *</label>
                                <input type="text" class="form-control" id="name" name="name" required>
                            </div>
                            <div class="col-md-6">
                                <label for="sku" class="form-label">SKU *</label>
                                <input type="text" class="form-control" id="sku" name="sku" required>
                                <small class="text-muted">Unique Stock Keeping Unit</small>
                            </div>
                            <div class="col-12">
                                <label for="short_description" class="form-label">Short Description</label>
                                <textarea class="form-control" id="short_description" name="short_description" rows="3"></textarea>
                            </div>
                            <div class="col-12">
                                <label for="long_description" class="form-label">Long Description</label>
                                <textarea class="form-control" id="long_description" name="long_description" rows="6"></textarea>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Pricing -->
                <div class="card mb-4">
                    <div class="card-header">
                        <i class="fas fa-tag me-1"></i>
                        Pricing
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="price" class="form-label">Price *</label>
                                <div class="input-group">
                                    <span class="input-group-text">$</span>
                                    <input type="number" class="form-control" id="price" name="price" step="0.01" min="0" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label for="compare_price" class="form-label">Compare at Price</label>
                                <div class="input-group">
                                    <span class="input-group-text">$</span>
                                    <input type="number" class="form-control" id="compare_price" name="compare_price" step="0.01" min="0">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label for="cost_price" class="form-label">Cost Price</label>
                                <div class="input-group">
                                    <span class="input-group-text">$</span>
                                    <input type="number" class="form-control" id="cost_price" name="cost_price" step="0.01" min="0">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Inventory -->
                <div class="card mb-4">
                    <div class="card-header">
                        <i class="fas fa-boxes me-1"></i>
                        Inventory
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="stock_quantity" class="form-label">Stock Quantity</label>
                                <input type="number" class="form-control" id="stock_quantity" name="stock_quantity" value="0" min="0">
                            </div>
                            <div class="col-md-6">
                                <label for="low_stock_threshold" class="form-label">Low Stock Threshold</label>
                                <input type="number" class="form-control" id="low_stock_threshold" name="low_stock_threshold" value="5" min="0">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Right Column - Settings -->
            <div class="col-lg-4">
                <!-- Status -->
                <div class="card mb-4">
                    <div class="card-header">
                        <i class="fas fa-cog me-1"></i>
                        Settings
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label for="category_id" class="form-label">Category *</label>
                            <select class="form-select" id="category_id" name="category_id" required>
                                <option value="">Select Category</option>
                                <?php while($cat = $categories->fetch_assoc()): ?>
                                <option value="<?php echo $cat['id']; ?>"><?php echo htmlspecialchars($cat['name']); ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="brand_id" class="form-label">Brand</label>
                            <select class="form-select" id="brand_id" name="brand_id">
                                <option value="">Select Brand</option>
                                <?php while($brand = $brands->fetch_assoc()): ?>
                                <option value="<?php echo $brand['id']; ?>"><?php echo htmlspecialchars($brand['name']); ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="tax_class" class="form-label">Tax Class</label>
                            <select class="form-select" id="tax_class" name="tax_class">
                                <option value="standard">Standard</option>
                                <option value="reduced">Reduced Rate</option>
                                <option value="zero">Zero Rate</option>
                                <option value="exempt">Exempt</option>
                            </select>
                        </div>
                        <hr>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="is_featured" name="is_featured">
                            <label class="form-check-label" for="is_featured">
                                Featured Product
                            </label>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="is_new" name="is_new" checked>
                            <label class="form-check-label" for="is_new">
                                New Product
                            </label>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="is_bestseller" name="is_bestseller">
                            <label class="form-check-label" for="is_bestseller">
                                Bestseller
                            </label>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="is_active" name="is_active" checked>
                            <label class="form-check-label" for="is_active">
                                Active
                            </label>
                        </div>
                    </div>
                </div>
                
                <!-- Sale Settings -->
                <div class="card mb-4">
                    <div class="card-header">
                        <i class="fas fa-percent me-1"></i>
                        Sale Settings
                    </div>
                    <div class="card-body">
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="is_on_sale" name="is_on_sale">
                            <label class="form-check-label" for="is_on_sale">
                                Put this product on sale
                            </label>
                        </div>
                        <div class="mb-3">
                            <label for="sale_price" class="form-label">Sale Price</label>
                            <div class="input-group">
                                <span class="input-group-text">$</span>
                                <input type="number" class="form-control" id="sale_price" name="sale_price" step="0.01" min="0">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="sale_start_date" class="form-label">Sale Start Date</label>
                            <input type="datetime-local" class="form-control" id="sale_start_date" name="sale_start_date">
                        </div>
                        <div class="mb-3">
                            <label for="sale_end_date" class="form-label">Sale End Date</label>
                            <input type="datetime-local" class="form-control" id="sale_end_date" name="sale_end_date">
                        </div>
                    </div>
                </div>
                
                <!-- Shipping -->
                <div class="card mb-4">
                    <div class="card-header">
                        <i class="fas fa-shipping-fast me-1"></i>
                        Shipping
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label for="weight" class="form-label">Weight (kg)</label>
                            <input type="number" class="form-control" id="weight" name="weight" step="0.01" min="0">
                        </div>
                        <div class="mb-3">
                            <label for="dimensions" class="form-label">Dimensions (L×W×H)</label>
                            <input type="text" class="form-control" id="dimensions" name="dimensions" placeholder="10×5×2">
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- SEO -->
        <div class="card mb-4">
            <div class="card-header">
                <i class="fas fa-search me-1"></i>
                SEO Settings
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-12">
                        <label for="meta_title" class="form-label">Meta Title</label>
                        <input type="text" class="form-control" id="meta_title" name="meta_title">
                        <small class="text-muted">Recommended: 50-60 characters</small>
                    </div>
                    <div class="col-12">
                        <label for="meta_description" class="form-label">Meta Description</label>
                        <textarea class="form-control" id="meta_description" name="meta_description" rows="3"></textarea>
                        <small class="text-muted">Recommended: 150-160 characters</small>
                    </div>
                    <div class="col-12">
                        <label for="meta_keywords" class="form-label">Meta Keywords</label>
                        <input type="text" class="form-control" id="meta_keywords" name="meta_keywords">
                        <small class="text-muted">Comma separated keywords</small>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Form Actions -->
        <div class="card mb-4">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <a href="products.php" class="btn btn-secondary">
                        <i class="fas fa-times"></i> Cancel
                    </a>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-save"></i> Save Product
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

<!-- Include CKEditor for rich text editing -->
<script src="https://cdn.ckeditor.com/4.16.2/standard/ckeditor.js"></script>
<script>
CKEDITOR.replace('long_description', {
    toolbar: [
        ['Bold', 'Italic', 'Underline', 'Strike', 'Subscript', 'Superscript'],
        ['NumberedList', 'BulletedList', 'Blockquote'],
        ['Link', 'Unlink', 'Image'],
        ['Styles', 'Format', 'Font', 'FontSize'],
        ['TextColor', 'BGColor'],
        ['Maximize', 'ShowBlocks']
    ],
    height: 300
});

// Toggle sale fields
document.getElementById('is_on_sale').addEventListener('change', function() {
    const saleFields = ['sale_price', 'sale_start_date', 'sale_end_date'];
    saleFields.forEach(field => {
        document.getElementById(field).disabled = !this.checked;
    });
});
</script>

<?php include 'includes/admin_footer.php'; ?>