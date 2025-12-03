<?php
session_start();
include '../dbConfig.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

if (!empty($_POST['add_product'])) {
    $name = trim($_POST['name']);
    $category = trim($_POST['category']);
    $price = floatval($_POST['price']);
    $added_by = $_SESSION['user']['username'];
    $imagePath = '';

    if (!empty($_FILES['image']['name'])) {
        $uploadDir = '../uploads/';
        if (!file_exists($uploadDir)) mkdir($uploadDir, 0777, true);
        $fileName = time() . '_' . basename($_FILES['image']['name']);
        $target = $uploadDir . $fileName;
        if (move_uploaded_file($_FILES['image']['tmp_name'], $target)) {
            $imagePath = 'uploads/' . $fileName;
        }
    }

    $_SESSION['flash'] = ['title' => 'Success!', 'text' => 'Product added successfully.', 'icon' => 'success'];
    $stmt = $pdo->prepare("INSERT INTO products (name, category, price, image, added_by, date_added) VALUES (?, ?, ?, ?, ?, NOW())");
    $stmt->execute([$name, $category, $price, $imagePath, $added_by]);
    header("Location: index.php");
    exit;
}

if (!empty($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $pdo->prepare("DELETE FROM products WHERE id=?")->execute([$id]);
    $_SESSION['flash'] = ['title' => 'Deleted!', 'text' => 'Product deleted successfully.', 'icon' => 'success'];
    header("Location: index.php");
    exit;
}

if (!empty($_POST['checkout'])) {
    $stmt = $pdo->prepare("INSERT INTO transactions (items, total, order_type, cashier, date_added) VALUES (?, ?, ?, ?, NOW())");
    $stmt->execute([
        $_POST['items'],
        $_POST['total'],
        $_POST['order_type'],
        $_SESSION['user']['username']
    ]);
    echo json_encode(['status' => 'success']);
    exit;
}

$start = $_GET['start'] ?? '';
$end = $_GET['end'] ?? '';
$params = [];
$query = "SELECT * FROM transactions";

if (!empty($start) && !empty($end)) {
    $query .= " WHERE DATE(date_added) BETWEEN ? AND ?";
    $params = [$start, $end];
}

$query .= " ORDER BY date_added DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

$products = $pdo->query("SELECT * FROM products ORDER BY date_added DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Yummy JamDog</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<link rel="stylesheet" href="../css/adindex.css">
</head>
<body>

<?php if (!empty($_SESSION['flash'])): ?>
<script>
Swal.fire({
    title: "<?= $_SESSION['flash']['title'] ?>",
    text: "<?= $_SESSION['flash']['text'] ?>",
    icon: "<?= $_SESSION['flash']['icon'] ?>",
    timer: 1500,
    showConfirmButton: false
});
</script>
<?php unset($_SESSION['flash']); endif; ?>


<div x-data="posApp()" x-cloak>

    
    <div x-show="screen === 'welcome'" class="screen active">
        <div class="d-flex align-items-center gap-2 mb-3">
            <img src="../img/logo.png" style="width:40px;height:auto;">
            <h1>Yummy JamDog! Order Now!</h1>
        </div>
        <p style="max-width:600px;margin:0 auto;font-size:16px;font-style:italic;">
            Yummy JamDog is where every bite is a frank-tastic jam session of flavor! We don’t just serve hotdogs, we relish making your taste buds sing!
            <br>Each Yummy JamDog is bun-believably good, loaded with flavor that hits all the right notes. So grab a dog, take a bite, and let the jammin’ begin!
        </p>
        <button class="btn btn-primary mt-3" x-on:click="screen = 'orderType'">Start Order</button>
    </div>

    
    <div x-show="screen === 'orderType'" class="screen">
        <div>
            <h1>Choose Order Type</h1>
            <p>Select Order Type:</p>
            <div class="d-flex gap-2 justify-content-center">
                <button class="btn btn-primary" x-on:click="setOrderType('Dine-In')">Dine-In</button>
                <button class="btn btn-secondary" x-on:click="setOrderType('Take-Out')">Take-Out</button>
            </div>
        </div>
    </div>

    
    <div x-show="screen === 'mainPOS'" class="screen container text-start">
        <nav class="navbar navbar-light bg-white shadow-sm mb-3">
            <div class="container-fluid d-flex justify-content-between">
                <span class="navbar-brand">Yummy JamDog (Admin)</span>
                <div class="d-flex align-items-center gap-3">
                    <span class="text-muted"><?= htmlspecialchars($_SESSION['user']['username']) ?> (Admin)</span>
                    <a href="logout.php" class="btn btn-outline-danger btn-sm">Logout</a>
                </div>
            </div>
        </nav>

        <div class="row">
            <div class="col-md-8">

                
                <div class="card mb-3">
                    <div class="card-header"><strong>Menu</strong></div>
                    <div class="card-body">
                        <div class="row g-3">
                            <?php foreach ($products as $p): ?>
                            <div class="col-md-6 col-lg-4">
                                <div class="card">
                                    <img src="../<?= htmlspecialchars($p['image']) ?>" class="product-img" onerror="this.src='https://placehold.co/300x200?text=No+Image'">
                                    <div class="card-body">
                                        <h5><?= htmlspecialchars($p['name']) ?></h5>
                                        <p class="small text-muted"><?= htmlspecialchars($p['category']) ?> · Added by: <?= htmlspecialchars($p['added_by']) ?></p>
                                        <p><strong>₱<?= number_format($p['price'],2) ?></strong></p>
                                        <div class="d-flex gap-2">
                                            <input type="number" class="form-control form-control-sm" min="1"
                                                   x-model.number="qtys[<?= $p['id'] ?>]" value="1">
                                            <button class="btn btn-primary btn-sm"
                                                    x-on:click="addToCart(<?= json_encode(['id'=>$p['id'],'name'=>$p['name'],'price'=>$p['price']]) ?>, qtys[<?= $p['id'] ?>] || 1)">
                                                Add to order
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                
                <div class="card mb-3">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span>Products Management</span>
                        <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addProductModal">Add Product</button>
                    </div>
                    <div class="card-body">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr><th>Img</th><th>Name</th><th>Category</th><th>Price</th><th>Added By</th><th>Date Added</th><th>Actions</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($products as $p): ?>
                                <tr>
                                    <td><img src="../<?= htmlspecialchars($p['image']) ?>" class="small-img" onerror="this.src='https://placehold.co/80x60?text=No+Img'"></td>
                                    <td><?= htmlspecialchars($p['name']) ?></td>
                                    <td><?= htmlspecialchars($p['category']) ?></td>
                                    <td>₱<?= number_format($p['price'],2) ?></td>
                                    <td><?= htmlspecialchars($p['added_by']) ?></td>
                                    <td><?= date('m/d/Y, g:i:s A', strtotime($p['date_added'])) ?></td>
                                    <td>
                                        <button type="button" class="btn btn-danger btn-sm"
                                                x-on:click="confirmDelete(<?= $p['id'] ?>, '<?= htmlspecialchars(addslashes($p['name'])) ?>')">
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

           
            <div class="col-md-4 order-panel">
                <div class="card mb-3">
                    <div class="card-header"><strong>Ordered Items</strong></div>
                    <div class="card-body">
                        <div x-show="cart.length === 0" class="small text-muted" style="min-height:150px;">Cart is empty</div>

                        <template x-for="(item, idx) in cart" :key="item.id">
                            <div class="d-flex justify-content-between mb-1">
                                <div>
                                    <strong x-text="item.name"></strong><br>
                                    <small>₱<span x-text="item.price.toFixed(2)"></span> × <span x-text="item.qty"></span></small>
                                </div>
                                <div>
                                    <button class="btn btn-sm btn-outline-secondary" x-on:click="changeQty(idx, -1)">-</button>
                                    <button class="btn btn-sm btn-outline-secondary" x-on:click="changeQty(idx, 1)">+</button>
                                    <button class="btn btn-sm btn-outline-danger" x-on:click="removeItem(idx)">x</button>
                                </div>
                            </div>
                        </template>

                        <div class="d-flex justify-content-between mt-3">
                            <strong>Total:</strong> <strong>₱<span x-text="cartTotal().toFixed(2)"></span></strong>
                        </div>

                        <div class="mt-3">
                            <input id="cashInput" class="form-control mb-2" placeholder="Enter amount here" type="number" min="0" step="0.01" x-model.number="cash">
                            <div class="d-grid gap-2">
                                <button class="btn btn-success" x-on:click="checkout()">Checkout</button>
                                <button class="btn btn-outline-secondary" x-on:click="clearCart()">Clear</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><strong>Reports</strong></div>
                    <div class="card-body">
                        <form class="mb-3 d-flex flex-column gap-2" method="GET">
                            <input type="date" name="start" value="<?= $_GET['start'] ?? '' ?>" class="form-control form-control-sm">
                            <input type="date" name="end" value="<?= $_GET['end'] ?? '' ?>" class="form-control form-control-sm">
                            <div class="d-flex gap-2">
                                <button class="btn btn-primary btn-sm">Filter</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" x-on:click="exportPDF()">Export PDF</button>
                                <button type="button" class="btn btn-outline-success btn-sm" x-on:click="viewReport()">View</button>
                            </div>
                        </form>
                        <div style="max-height:200px; overflow:auto;">
                            <table class="table table-sm" id="reportTable" x-ref="reportTable">
                                <thead><tr><th>Date</th><th>Order Type</th><th>Items</th><th>Amount</th><th>Cashier</th></tr></thead>
                                <tbody>
                                    <?php $total=0; foreach ($transactions as $t): $total+=$t['total']; ?>
                                    <tr>
                                        <td><?= date('m/d/Y, g:i:s A', strtotime($t['date_added'])) ?></td>
                                        <td><?= htmlspecialchars($t['order_type']) ?></td>
                                        <td><?= htmlspecialchars($t['items']) ?></td>
                                        <td>₱<?= number_format($t['total'],2) ?></td>
                                        <td><?= htmlspecialchars($t['cashier']) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <tr class="table-info"><td colspan="3"><strong>TOTAL</strong></td><td colspan="2"><strong>₱<?= number_format($total,2) ?></strong></td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <div class="modal fade" id="addProductModal" tabindex="-1">
        <div class="modal-dialog">
            <form method="POST" enctype="multipart/form-data" class="modal-content">
                <div class="modal-header"><h5 class="modal-title">Add Product</h5></div>
                <div class="modal-body">
                    <input name="name" class="form-control mb-2" placeholder="Name" required>
                    <input name="category" class="form-control mb-2" placeholder="Category" required>
                    <input name="price" type="number" class="form-control mb-2" placeholder="Price" required>
                    <input name="image" type="file" class="form-control mb-2" accept="image/*" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" name="add_product">Add</button>
                </div>
            </form>
        </div>
    </div>

</div> 

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<
<script>
function posApp() {
    return {
       
        screen: 'welcome', 
        orderType: '',

        qtys: {},    
        cart: [],
        cash: 0,

        
        setOrderType(type) {
            this.orderType = type;
            this.screen = 'mainPOS';
        },

        addToCart(product, qty = 1) {
            qty = parseInt(qty) || 1;
            const existing = this.cart.find(i => i.id === product.id);
            if (existing) {
                existing.qty += qty;
            } else {
                this.cart.push({ id: product.id, name: product.name, price: parseFloat(product.price), qty });
            }
            this.qtys[product.id] = 1;
        },

        changeQty(index, delta) {
            if (this.cart[index]) {
                this.cart[index].qty += delta;
                if (this.cart[index].qty <= 0) {
                    this.cart.splice(index, 1);
                }
            }
        },

        removeItem(index) {
            this.cart.splice(index, 1);
        },

        clearCart() {
            this.cart = [];
        },

        cartTotal() {
            return this.cart.reduce((a, b) => a + (b.price * b.qty), 0);
        },

        confirmDelete(id, name) {
            Swal.fire({
                title: 'Delete this product?',
                text: `Delete "${name}" — This cannot be undone.`,
                icon: 'warning',
                showCancelButton: true
            }).then(res => {
                if (res.isConfirmed) {
                    window.location = '?delete=' + id;
                }
            });
        },

        checkout() {
            if (!this.orderType) {
                Swal.fire('Please select order type first!', '', 'warning');
                return;
            }
            if (this.cart.length === 0) {
                Swal.fire('Empty', 'Add items first', 'warning');
                return;
            }
            const total = this.cartTotal();
            if (isNaN(this.cash) || this.cash < total) {
                Swal.fire('Insufficient', 'Not enough cash', 'error');
                return;
            }
            const change = (this.cash - total).toFixed(2);
            Swal.fire({
                title: 'Confirm Checkout?',
                text: `Order: ${this.orderType} | Total: ₱${total.toFixed(2)} | Change: ₱${change}`,
                icon: 'question',
                showCancelButton: true
            }).then(res => {
                if (res.isConfirmed) {
                    const data = new FormData();
                    data.append('checkout', '1');
                    data.append('items', this.cart.map(i => `${i.name} (${i.qty})`).join(', '));
                    data.append('total', total);
                    data.append('order_type', this.orderType);

                    fetch('index.php', { method: 'POST', body: data })
                        .then(r => r.json())
                        .then(resp => {
                            if (resp.status === 'success') {
                                Swal.fire('Success', `Change: ₱${change}`, 'success').then(() => location.reload());
                            } else {
                                Swal.fire('Error', 'Checkout failed', 'error');
                            }
                        })
                        .catch(() => Swal.fire('Error', 'Network error', 'error'));
                }
            });
        },

        exportPDF() {
            const { jsPDF } = window.jspdf;
            const doc = new jsPDF();

            doc.setFont("cursive", "bold");
            doc.setFontSize(12);
            doc.setTextColor(255, 105, 180);
            doc.text("Yummy Jamdog Admin Sales Report", 10, 10);

            doc.setFont("cursive", "normal");
            doc.setFontSize(10);
            doc.setTextColor(255, 105, 180);

            let y = 20;
            const rows = this.$refs.reportTable.querySelectorAll("tbody tr");
            rows.forEach(tr => {
                if (tr.classList.contains('table-info')) return;
                doc.text(tr.innerText.replace(/\s+/g, ' ').trim(), 10, y);
                y += 8;
                if (y > 280) {
                    doc.addPage();
                    y = 10;
                }
            });

            doc.save("Admin_Sales_Report.pdf");
        },

        viewReport() {
            const tableHTML = this.$refs.reportTable.outerHTML;
            Swal.fire({
                title: 'Sales Report',
                html: `<div style='max-height:60vh;overflow:auto;'>${tableHTML}</div>`,
                width: '80%',
                showCloseButton: true
            });
        }

    };
}
</script>
<script src="https://cdn.jsdelivr.net/npm/alpinejs@3.12.0/dist/cdn.min.js" defer></script>

</body>
</html>
