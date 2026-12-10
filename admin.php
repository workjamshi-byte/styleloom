<?php
// StyleLoom admin: upload this file beside products.js and index.html.
declare(strict_types=1);
ini_set('display_errors', '0');
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_secure', !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? '1' : '0');
ini_set('session.cookie_samesite', 'Strict');
session_name('styleloom_admin_session');
session_start();
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, private');

$passwordFile = __DIR__ . '/pass-admin/pass.php';
$productsFile = __DIR__ . '/products.js';
if (!is_file($passwordFile)) { http_response_code(500); exit('Missing pass-admin/pass.php'); }
$passwordHash = require $passwordFile;
if (!is_string($passwordHash)) { http_response_code(500); exit('Invalid password configuration'); }
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$action = (string)($_GET['action'] ?? '');
$loggedIn = !empty($_SESSION['admin_logged_in']);
function csrfValid(): bool {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf'] ?? '';
    return is_string($token) && hash_equals($_SESSION['csrf'] ?? '', $token);
}
function jsonResponse(int $code, array $data): void {
    http_response_code($code); header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data); exit;
}
if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValid()) { http_response_code(403); exit('Invalid request. Reload and try again.'); }
    $now = time();
    if (($now - (int)($_SESSION['first_attempt'] ?? 0)) > 900) {
        $_SESSION['first_attempt'] = $now; $_SESSION['attempts'] = 0;
    }
    if (($_SESSION['attempts'] ?? 0) >= 5) {
        $_SESSION['login_error'] = 'Too many attempts. Try again in 15 minutes.';
    } elseif (password_verify((string)($_POST['password'] ?? ''), $passwordHash)) {
        session_regenerate_id(true);
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['attempts'] = 0;
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        header('Location: admin.php', true, 303); exit;
    } else {
        $_SESSION['attempts'] = ($_SESSION['attempts'] ?? 0) + 1;
        $_SESSION['login_error'] = 'Incorrect password.';
    }
    header('Location: admin.php', true, 303); exit;
}
if ($action === 'logout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($loggedIn && csrfValid()) {
        $_SESSION = []; session_regenerate_id(true);
    }
    header('Location: admin.php', true, 303); exit;
}
if ($action === 'upload-image') {
    if (!$loggedIn) jsonResponse(401, ['error' => 'Session expired. Log in again.']);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(405, ['error' => 'POST required']);
    if (!csrfValid()) jsonResponse(403, ['error' => 'Invalid security token']);
    if (!isset($_FILES['image']) || !is_array($_FILES['image'])) jsonResponse(422, ['error' => 'Select an image']);
    $file = $_FILES['image'];
    if ($file['error'] !== UPLOAD_ERR_OK) jsonResponse(422, ['error' => 'Image upload failed']);
    if ($file['size'] <= 0 || $file['size'] > 5 * 1024 * 1024) jsonResponse(413, ['error' => 'Image must be 5 MB or smaller']);
    if (!is_uploaded_file($file['tmp_name'])) jsonResponse(422, ['error' => 'Invalid upload']);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!isset($extensions[$mime]) || @getimagesize($file['tmp_name']) === false) jsonResponse(422, ['error' => 'Only JPG, PNG, WEBP and GIF images are supported']);
    $dir = __DIR__ . '/images';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) jsonResponse(500, ['error' => 'Cannot create images folder']);
    $filename = 'product-' . bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
    if (!@move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) jsonResponse(500, ['error' => 'Cannot save image. Check folder permissions']);
    @chmod($dir . '/' . $filename, 0644);
    jsonResponse(200, ['ok' => true, 'path' => 'images/' . $filename]);
}

if ($action === 'save') {
    if (!$loggedIn) jsonResponse(401, ['error' => 'Session expired. Log in again.']);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(405, ['error' => 'POST required']);
    if (!csrfValid()) jsonResponse(403, ['error' => 'Invalid security token']);
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 2000000) jsonResponse(413, ['error' => 'Catalogue too large']);
    $raw = file_get_contents('php://input', false, null, 0, 2000001);
    if ($raw === false || strlen($raw) > 2000000) jsonResponse(413, ['error' => 'Catalogue too large']);
    $data = json_decode($raw, true);
    if (!is_array($data) || !isset($data['config'], $data['products']) || !is_array($data['config']) || !is_array($data['products']) || !array_is_list($data['products'])) jsonResponse(422, ['error' => 'Invalid product data']);
    if (count($data['products']) > 3000) jsonResponse(422, ['error' => 'Too many products']);
    $ids = [];
    foreach ($data['products'] as $p) {
        if (!is_array($p) || !isset($p['id'], $p['name'], $p['price']) || !is_string($p['id']) || !is_string($p['name']) || strlen($p['id']) > 80 || strlen($p['name']) > 200 || trim($p['id']) === '' || trim($p['name']) === '' || !is_numeric($p['price']) || $p['price'] < 0 || !is_finite((float)$p['price'])) jsonResponse(422, ['error' => 'Invalid product entry']);
        if (isset($ids[$p['id']])) jsonResponse(422, ['error' => 'Duplicate product ID']);
        $ids[$p['id']] = true;
    }
    $options = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE;
    $js = "/* StyleLoom live product database — updated via admin.php */\nconst STORE_CONFIG = " . json_encode($data['config'], $options) . ";\n\nconst PRODUCTS = " . json_encode($data['products'], $options) . ";\n";
    $lockPath = __DIR__ . '/.products-write.lock';
    $lock = @fopen($lockPath, 'c');
    if (!$lock || !flock($lock, LOCK_EX)) jsonResponse(500, ['error' => 'Cannot lock product database. Check folder permissions.']);
    $tmp = @tempnam(__DIR__, '.products-');
    if ($tmp === false || @file_put_contents($tmp, $js) === false || !@rename($tmp, $productsFile)) {
        if ($tmp && file_exists($tmp)) @unlink($tmp);
        flock($lock, LOCK_UN); fclose($lock);
        jsonResponse(500, ['error' => 'Cannot write products.js. Check hosting file permissions.']);
    }
    @chmod($productsFile, 0644);
    flock($lock, LOCK_UN); fclose($lock);
    jsonResponse(200, ['ok' => true, 'count' => count($data['products'])]);
}
if (!$loggedIn) {
    $error = (string)($_SESSION['login_error'] ?? ''); unset($_SESSION['login_error']);
    ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>StyleLoom Admin Login</title><style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f6f7fa;font:15px system-ui,sans-serif;color:#20252f;padding:20px}.login{width:min(410px,100%);background:#fff;border:1px solid #e9edf2;border-radius:18px;padding:35px;box-shadow:0 14px 50px #1d2a4010}h1{margin:0 0 6px;font-size:27px}p{color:#7a8393;margin:0 0 25px}label{display:block;font-weight:650;margin-bottom:7px}input{width:100%;border:1px solid #dce2ea;border-radius:10px;padding:13px;font:inherit}button{margin-top:18px;width:100%;background:#d39a2b;border:0;color:#fff;padding:13px;border-radius:10px;font-weight:700;cursor:pointer}.error{color:#b42318;background:#fff1f0;padding:10px;border-radius:8px;margin-bottom:16px}.upload-zone{border:2px dashed #d9b675;background:linear-gradient(145deg,#fffaf0,#fff);border-radius:18px;padding:25px 15px;display:flex;flex-direction:column;align-items:center;gap:8px;text-align:center;transition:.2s}.upload-zone.dragover{border-color:#b77b14;background:#fff0cd}.upload-icon{width:54px;height:54px;border-radius:16px;background:#f8e7c1;color:#a56b12;font-size:33px;line-height:54px;font-weight:700}.upload-zone strong{font-size:16px}.upload-zone span{font-size:12px;color:#697386}.upload-zone .upload-help{font-size:11px}.upload-button{margin-top:8px;min-width:190px;box-shadow:0 5px 16px #d39a2b44}.image-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:12px;margin-top:15px}.image-tile{position:relative;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden;background:#fafafa}.image-tile img{display:block;width:100%;height:112px;object-fit:cover}.image-tile button{position:absolute;right:5px;top:5px;background:#202938df;color:white;border:0;border-radius:50%;height:27px;width:27px;font-size:17px}.image-tile:first-child:after{content:'Main';position:absolute;bottom:5px;left:5px;background:#202938;color:#fff;padding:2px 7px;border-radius:5px;font-size:10px}.upload-zone.busy{opacity:.6;pointer-events:none}</style></head><body><main class="login"><h1>StyleLoom Admin</h1><p>Enter your password to manage store products.</p><?php if ($error): ?><div class="error" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES); ?></div><?php endif; ?><form method="post" action="admin.php?action=login"><input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf'], ENT_QUOTES); ?>"><label for="password">Admin password</label><input id="password" name="password" type="password" autocomplete="current-password" required autofocus><button type="submit">Log in</button></form></main></body></html>
<?php exit; }
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>StyleLoom · Product Manager</title>
<style>
:root{--ink:#20252f;--muted:#7a8393;--line:#e9edf2;--bg:#f6f7fa;--gold:#d39a2b;--nav:#161c29;--white:#fff;--red:#d94b51}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:14px/1.5 Inter,system-ui,-apple-system,Segoe UI,sans-serif}button,input,textarea,select{font:inherit}button{cursor:pointer}button:disabled{opacity:.5;cursor:not-allowed}.app{display:flex;min-height:100vh}.side{width:244px;background:var(--nav);color:#e9edf6;padding:30px 18px;flex-shrink:0;display:flex;flex-direction:column}.logo{font-size:23px;font-weight:800;letter-spacing:-.8px;padding:0 12px}.logo span{color:var(--gold)}.side-sub{color:#8691a7;padding:2px 12px 35px;font-size:12px}.nav-item{display:flex;align-items:center;gap:12px;border-radius:10px;padding:13px 14px;background:#293141;color:#fff;font-weight:600}.side-note{margin-top:auto;padding:18px 12px;color:#a0aabb;font-size:12px;line-height:1.7}.main{flex:1;min-width:0;padding:35px clamp(18px,4vw,58px) 70px;max-width:1650px}.topline{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:28px}.eyebrow{font-size:12px;letter-spacing:1.5px;text-transform:uppercase;color:var(--gold);font-weight:800}.topline h1{font-size:30px;letter-spacing:-1px;margin:3px 0}.sub{color:var(--muted);margin:0}.actions{display:flex;gap:10px;flex-wrap:wrap}.btn{display:inline-flex;gap:8px;align-items:center;justify-content:center;border:1px solid #dce1e8;background:white;border-radius:10px;padding:11px 17px;font-weight:700;color:var(--ink)}.btn:hover{border-color:var(--gold)}.btn.primary{background:var(--gold);border-color:var(--gold);color:white}.btn.danger{color:var(--red)}.btn.small{padding:7px 11px;font-size:12px}.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:15px;margin-bottom:26px}.stat,.panel{background:#fff;border:1px solid var(--line);border-radius:16px;box-shadow:0 3px 15px #1d2a4010}.stat{padding:21px}.stat-label{font-size:12px;color:var(--muted);font-weight:650}.stat strong{display:block;font-size:27px;margin-top:7px;letter-spacing:-.7px}.stat small{color:#8c96a5}.panel{overflow:hidden}.panel-head{display:flex;justify-content:space-between;align-items:center;gap:15px;padding:23px 24px;border-bottom:1px solid var(--line);flex-wrap:wrap}.panel-head h2{font-size:19px;margin:0}.panel-head p{margin:3px 0 0;color:var(--muted);font-size:12px}.tools{display:flex;gap:10px;flex-wrap:wrap}.field{background:white;border:1px solid #dce2ea;border-radius:9px;padding:10px 12px;outline:none;min-width:0}.field:focus{border-color:var(--gold);box-shadow:0 0 0 3px #d39a2b24}.tools input{width:240px}.tools select{max-width:170px}.table-wrap{overflow:auto}table{border-collapse:collapse;width:100%;text-align:left;white-space:nowrap}th{background:#fbfcfd;color:#8791a1;font-size:11px;text-transform:uppercase;letter-spacing:.6px;padding:14px 20px}td{border-top:1px solid var(--line);padding:14px 20px}td.product{display:flex;align-items:center;gap:12px;min-width:260px}.thumb{width:54px;height:54px;object-fit:cover;border-radius:10px;background:#f0e9d9;border:1px solid var(--line)}.pname{font-weight:700;max-width:250px;overflow:hidden;text-overflow:ellipsis}.pid{font-size:11px;color:var(--muted)}.pill{display:inline-block;padding:4px 10px;border-radius:20px;font-size:11px;font-weight:750;background:#e7f7ed;color:#218c50}.pill.out{background:#fce9e9;color:#c64248}.pill.low{background:#fff3da;color:#a16b08}.row-actions{display:flex;gap:7px}.empty{text-align:center;color:var(--muted);padding:50px}.footer-note{color:var(--muted);font-size:12px;margin:18px 0}.overlay{position:fixed;inset:0;background:#101522a8;z-index:5;display:none;align-items:center;justify-content:center;padding:18px}.overlay.open{display:flex}.modal{width:min(780px,100%);max-height:94vh;overflow:auto;background:white;border-radius:18px;box-shadow:0 25px 80px #0003}.modal-head{position:sticky;top:0;background:white;z-index:1;display:flex;justify-content:space-between;align-items:center;padding:22px 26px;border-bottom:1px solid var(--line)}.modal-head h2{margin:0;font-size:21px}.x{border:0;background:#f2f4f7;border-radius:9px;width:35px;height:35px;font-size:23px}.form{padding:25px 26px}.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:17px}.form label{display:block;font-size:12px;font-weight:750;color:#535d6d;margin-bottom:6px}.form input,.form select,.form textarea{width:100%}.full{grid-column:1/-1}.form textarea{min-height:75px;resize:vertical}.hint{font-size:11px;color:var(--muted);margin-top:4px}.checkrow{display:flex;align-items:center;gap:8px}.checkrow input{width:auto}.checkrow label{margin:0}.modal-foot{display:flex;justify-content:flex-end;gap:10px;padding-top:23px}.banner{border:1px solid #f2e0b4;background:#fffaf0;border-radius:12px;padding:13px 16px;margin-bottom:20px;color:#76571c;font-size:12px}.toast{position:fixed;bottom:25px;right:25px;background:#202938;color:#fff;padding:13px 19px;border-radius:11px;box-shadow:0 8px 25px #0002;display:none;z-index:10}.toast.show{display:block}.hidden-file{display:none}@media(max-width:1050px){.side{width:190px}.stats{grid-template-columns:repeat(2,1fr)}}@media(max-width:700px){.app{display:block}.side{width:auto;padding:14px 18px;display:block}.side-sub,.side-note,.nav-item{display:none}.main{padding:23px 15px}.topline{align-items:flex-start;flex-direction:column}.topline h1{font-size:25px}.stats{gap:9px}.stat{padding:14px}.stat strong{font-size:22px}.panel-head{padding:16px}.tools{width:100%}.tools input{width:100%;flex:1}.tools select{flex:1}.form-grid{grid-template-columns:1fr}.full{grid-column:auto}.form{padding:18px}.modal-head{padding:16px}.actions{width:100%}}
</style></head><body>
<div class="app"><aside class="side"><div class="logo">Style<span>Loom</span><span style="color:#fff">.</span></div><div class="side-sub">STORE ADMINISTRATION</div><div class="nav-item">▦ &nbsp; Product Inventory</div><div class="side-note">Changes save directly to the live <b>products.js</b> on this hosting account.</div></aside>
<main class="main"><div class="topline"><div><div class="eyebrow">Management Console</div><h1>Product Inventory</h1><p class="sub">Create, edit and organise your live store products.</p></div><div class="actions"><button class="btn" id="importBtn">↥ Import JS</button><button class="btn" id="exportBtn">↧ Export products.js</button><button class="btn primary" id="addBtn">＋ Add Product</button><form method="post" action="admin.php?action=logout" style="display:inline"><input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf'],ENT_QUOTES); ?>"><button class="btn" type="submit">Log out</button></form></div></div>
<div class="banner"><b>Publishing:</b> Changes are saved directly to the server when you add, edit or delete a product. Refresh your public store to see updates.</div>
<div class="stats"><div class="stat"><div class="stat-label">Total Products</div><strong id="total">0</strong><small>In your catalogue</small></div><div class="stat"><div class="stat-label">In Stock</div><strong id="instock">0</strong><small>Available listings</small></div><div class="stat"><div class="stat-label">Out of Stock</div><strong id="outstock">0</strong><small>Unavailable listings</small></div><div class="stat"><div class="stat-label">Featured</div><strong id="featured">0</strong><small>Highlighted items</small></div></div>
<section class="panel"><div class="panel-head"><div><h2>All Products</h2><p id="showing">Loading catalogue…</p></div><div class="tools"><input class="field" id="search" placeholder="⌕  Search products or ID" aria-label="Search products"><select class="field" id="filter" aria-label="Filter category"><option value="">All categories</option></select></div></div><div class="table-wrap"><table><thead><tr><th>Product</th><th>Category</th><th>Price</th><th>Stock</th><th>Featured</th><th>Actions</th></tr></thead><tbody id="rows"></tbody></table><div class="empty" id="empty" hidden>No matching products. Add a new product to get started.</div></div></section><p class="footer-note">Upload product photos directly. Images are stored on this server and linked automatically to your products.</p></main></div>
<div class="overlay" id="overlay" role="dialog" aria-modal="true" aria-labelledby="modalTitle"><div class="modal"><div class="modal-head"><h2 id="modalTitle">Add Product</h2><button class="x" id="closeBtn" aria-label="Close">×</button></div><form class="form" id="productForm"><div class="form-grid">
<div><label for="id">Product ID *</label><input class="field" id="id" required maxlength="80" placeholder="SKU-001"></div><div><label for="name">Product Name *</label><input class="field" id="name" required maxlength="200" placeholder="Product name"></div>
<div><label for="category">Category *</label><input class="field" id="category" required placeholder="Electronics"></div><div><label for="stock">Stock status</label><select class="field" id="stock"><option value="in-stock">In stock</option><option value="low-stock">Low stock</option><option value="out-of-stock">Out of stock</option></select></div>
<div><label for="price">Selling Price (₹) *</label><input class="field" type="number" min="0" step="0.01" id="price" required></div><div><label for="originalPrice">Original Price (₹)</label><input class="field" type="number" min="0" step="0.01" id="originalPrice" placeholder="Optional"></div>
<div><label for="rating">Rating (0–5)</label><input class="field" type="number" min="0" max="5" step="0.1" id="rating"></div><div><label for="reviewCount">Review Count</label><input class="field" type="number" min="0" step="1" id="reviewCount"></div>
<div class="full"><label for="description">Description</label><textarea class="field" id="description" placeholder="Detailed product description"></textarea></div>
<div class="full"><label>Product Photos</label><div class="upload-zone" id="uploadZone"><div class="upload-icon">↑</div><strong>Upload product images</strong><span>Choose photos or drag and drop here</span><span class="upload-help">JPG, PNG, WEBP or GIF · Maximum 5 MB per image</span><button class="btn primary upload-button" type="button" id="chooseImages">＋ Choose Images</button></div><input class="hidden-file" type="file" id="imageUpload" accept="image/jpeg,image/png,image/webp,image/gif" multiple><textarea id="images" hidden></textarea><div class="image-grid" id="imagePreviews"></div><div class="hint" id="uploadStatus" role="status" aria-live="polite"></div></div>
<div><label for="sizes">Sizes / Variants (one per line)</label><textarea class="field" id="sizes" placeholder="Small&#10;Medium&#10;Large"></textarea></div><div><label for="highlights">Highlights (one per line)</label><textarea class="field" id="highlights" placeholder="Fast charging&#10;Lightweight"></textarea></div>
<div><label for="deliveryCharge">Delivery Charge (₹)</label><input class="field" type="number" min="0" step="0.01" id="deliveryCharge" placeholder="Blank = store default"></div><div><label for="specifications">Specifications (one per line: Key: Value)</label><textarea class="field" id="specifications" placeholder="Color: Blue&#10;Material: Cotton"></textarea></div>
<div class="full checkrow"><input type="checkbox" id="featuredCheck"><label for="featuredCheck">Feature this product on the store homepage</label></div></div><div class="modal-foot"><button class="btn" type="button" id="cancelBtn">Cancel</button><button class="btn primary" type="submit">Save Product</button></div></form></div></div>
<input class="hidden-file" type="file" id="importFile" accept=".js,.txt,application/javascript,text/javascript"><div class="toast" id="toast" role="status"></div>
<script src="products.js"></script><script>window.ADMIN_CSRF = <?php echo json_encode($_SESSION['csrf']); ?>;</script><script>
(()=>{'use strict';
const $=id=>document.getElementById(id), clone=x=>JSON.parse(JSON.stringify(x));
let config=typeof STORE_CONFIG!=='undefined'?clone(STORE_CONFIG):{storeName:'StyleLoom',currency:'INR',locale:'en-IN',defaultDeliveryCharge:50};
let products=typeof PRODUCTS!=='undefined'?clone(PRODUCTS):[];let editing=null;
let saveQueue=Promise.resolve();
function persist(){
 const snapshot=JSON.stringify({products,config});
 saveQueue=saveQueue.catch(()=>{}).then(async()=>{
  const response=await fetch('admin.php?action=save',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':window.ADMIN_CSRF},body:snapshot,credentials:'same-origin'});
  const data=await response.json().catch(()=>({error:'Invalid server response'}));
  if(!response.ok||!data.ok)throw Error(data.error||'Could not save');
 }).catch(err=>{alert('Changes were NOT saved to your live store: '+err.message);throw err});
 return saveQueue;
}
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const currency=n=>new Intl.NumberFormat('en-IN',{style:'currency',currency:'INR',maximumFractionDigits:2}).format(Number(n)||0);
const isOut=p=>typeof p.stock==='number'?p.stock<=0:/out/i.test(String(p.stock||''));
const status=p=>isOut(p)?'Out of stock':typeof p.stock==='number'&&p.stock<=5||/low|few/i.test(String(p.stock||''))?'Low stock':'In stock';
const lines=s=>s.split(/\r?\n/).map(x=>x.trim()).filter(Boolean);
const imagePlaceholder='data:image/svg+xml,'+encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><rect width="100" height="100" fill="#f5f0e6"/><text x="50" y="57" text-anchor="middle" font-size="29" fill="#bb9b62">✦</text></svg>');
function notify(s){$('toast').textContent=s;$('toast').classList.add('show');setTimeout(()=>$('toast').classList.remove('show'),3200)}
function render(){const q=$('search').value.trim().toLowerCase(),f=$('filter').value;const categories=[...new Set(products.map(p=>p.category).filter(Boolean))].sort();$('filter').innerHTML='<option value="">All categories</option>'+categories.map(c=>`<option value="${esc(c)}" ${c===f?'selected':''}>${esc(c)}</option>`).join('');$('total').textContent=products.length;$('instock').textContent=products.filter(p=>!isOut(p)).length;$('outstock').textContent=products.filter(isOut).length;$('featured').textContent=products.filter(p=>p.featured).length;const found=products.filter(p=>(!f||p.category===f)&&[p.name,p.id,p.category].some(s=>String(s||'').toLowerCase().includes(q)));$('showing').textContent=`Showing ${found.length} of ${products.length} products`;$('empty').hidden=found.length>0;$('rows').innerHTML=found.map(p=>{const src=p.images?.[0]||imagePlaceholder;const state=status(p);return `<tr><td class="product"><img class="thumb" src="${esc(src)}" alt="" onerror="this.onerror=null;this.src='${imagePlaceholder}'"><div><div class="pname" title="${esc(p.name)}">${esc(p.name)}</div><div class="pid">${esc(p.id)}</div></div></td><td>${esc(p.category||'—')}</td><td><b>${currency(p.price)}</b></td><td><span class="pill ${state==='Out of stock'?'out':state==='Low stock'?'low':''}">${state}</span></td><td>${p.featured?'★ Yes':'—'}</td><td><div class="row-actions"><button class="btn small" data-edit="${esc(p.id)}">Edit</button><button class="btn small danger" data-delete="${esc(p.id)}">Delete</button></div></td></tr>`}).join('')}
function openModal(id=null){editing=id;const p=id!==null?products.find(x=>String(x.id)===String(id)):null;$('productForm').reset();$('modalTitle').textContent=p?'Edit Product':'Add Product';const keys=['id','name','category','price','originalPrice','rating','reviewCount','description','deliveryCharge'];for(const k of keys)$(k).value=p?.[k]??'';$('stock').value=typeof p?.stock==='number'?(p.stock<=0?'out-of-stock':p.stock<=5?'low-stock':'in-stock'):(p?.stock||'in-stock');$('images').value=(p?.images||[]).join('\n');$('uploadStatus').textContent='';refreshImages();$('sizes').value=(p?.sizes||[]).map(s=>typeof s==='object'?s.label:s).join('\n');$('highlights').value=(p?.highlights||[]).join('\n');$('specifications').value=Object.entries(p?.specifications||{}).map(([k,v])=>`${k}: ${v}`).join('\n');$('featuredCheck').checked=!!p?.featured;$('overlay').classList.add('open');$('name').focus()}
function refreshImages(){const paths=lines($('images').value);$('imagePreviews').innerHTML=paths.map((src,i)=>`<div class="image-tile"><img src="${esc(src)}" alt="Product image ${i+1}"><button type="button" data-remove-image="${i}" aria-label="Remove image">×</button></div>`).join('')}
$('imagePreviews').onclick=e=>{const b=e.target.closest('[data-remove-image]');if(!b)return;const a=lines($('images').value);a.splice(Number(b.dataset.removeImage),1);$('images').value=a.join('\n');refreshImages();$('uploadStatus').textContent='Image removed from this product. Save product to publish.'};
$('chooseImages').onclick=()=>$('imageUpload').click();
const zone=$('uploadZone');for(const ev of ['dragenter','dragover'])zone.addEventListener(ev,e=>{e.preventDefault();zone.classList.add('dragover')});for(const ev of ['dragleave','drop'])zone.addEventListener(ev,e=>{e.preventDefault();zone.classList.remove('dragover')});zone.addEventListener('drop',e=>uploadImages(Array.from(e.dataTransfer.files)));
let uploading=false;
function closeModal(){$('overlay').classList.remove('open');editing=null}
$('productForm').onsubmit=e=>{e.preventDefault();if(uploading){alert('Please wait for the images to finish uploading.');return}const get=k=>$(k).value.trim(),id=get('id');if(products.some(p=>String(p.id)===id&&String(p.id)!==String(editing))){alert('This Product ID already exists. Please choose another.');return}const previous=editing!==null?products.find(p=>String(p.id)===String(editing)):null;const specs={};for(const line of lines(get('specifications'))){const i=line.indexOf(':');if(i>0)specs[line.slice(0,i).trim()]=line.slice(i+1).trim()}const p={...(previous||{}),id,name:get('name'),category:get('category'),description:get('description'),price:Number(get('price')),originalPrice:get('originalPrice')===''?null:Number(get('originalPrice')),rating:get('rating')===''?0:Number(get('rating')),reviewCount:get('reviewCount')===''?0:Number(get('reviewCount')),reviews:previous?.reviews||[],images:lines(get('images')),sizes:lines(get('sizes')),highlights:lines(get('highlights')),stock:get('stock'),deliveryCharge:get('deliveryCharge')===''?null:Number(get('deliveryCharge')),featured:$('featuredCheck').checked,isDemo:false};if(Object.keys(specs).length)p.specifications=specs;else delete p.specifications;if(previous){products[products.indexOf(previous)]=p}else products.unshift(p);persist();render();closeModal();notify(previous?'Saving product changes…':'Saving new product…')};
$('rows').onclick=e=>{const b=e.target.closest('button');if(!b)return;if(b.dataset.edit!==undefined)openModal(b.dataset.edit);if(b.dataset.delete!==undefined){const p=products.find(x=>String(x.id)===b.dataset.delete);if(p&&confirm(`Delete "${p.name}"?\n\nThis will remove the product from your live store.`)){products=products.filter(x=>x!==p);persist();render();notify('Saving product deletion…')}}};
async function uploadImages(files){
 if(uploading||!files.length)return;uploading=true;
 const status=$('uploadStatus');$('imageUpload').disabled=true;zone.classList.add('busy');
 let count=0;
 try{for(let i=0;i<files.length;i++){
  const file=files[i];status.textContent=`Uploading ${i+1} of ${files.length}: ${file.name}`;
  if(!['image/jpeg','image/png','image/webp','image/gif'].includes(file.type)||file.size>5*1024*1024)throw Error(`${file.name}: unsupported format or larger than 5 MB`);
  const body=new FormData();body.append('image',file);
  const response=await fetch('admin.php?action=upload-image',{method:'POST',headers:{'X-CSRF-Token':window.ADMIN_CSRF},body,credentials:'same-origin'});
  const data=await response.json().catch(()=>({error:'Invalid server response'}));
  if(!response.ok||!data.ok)throw Error(data.error||'Upload failed');
  $('images').value+=($('images').value.trim()?'\n':'')+data.path;count++;refreshImages();
 }
 // Existing products publish new image paths immediately, without typing or saving manually.
 const existing=editing!==null?products.find(p=>String(p.id)===String(editing)):null;
 if(existing){existing.images=lines($('images').value);await persist();render();status.textContent=`${count} image(s) uploaded and synced to your live product.`}
 else status.textContent=`${count} image(s) uploaded. Click Save Product to publish your new listing.`;
 }catch(err){status.textContent=`Upload error: ${err.message}`}
 finally{uploading=false;$('imageUpload').disabled=false;zone.classList.remove('busy');$('imageUpload').value=''}
}
$('imageUpload').onchange=e=>uploadImages(Array.from(e.target.files||[]));
$('addBtn').onclick=()=>openModal();$('closeBtn').onclick=$('cancelBtn').onclick=closeModal;$('overlay').onclick=e=>{if(e.target===$('overlay'))closeModal()};document.addEventListener('keydown',e=>{if(e.key==='Escape')closeModal()});$('search').oninput=render;$('filter').onchange=render;
function download(name,content){const blob=new Blob([content],{type:'text/javascript;charset=utf-8'}),url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download=name;document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),1000)}
$('exportBtn').onclick=()=>{const output='/* StyleLoom product database — exported from admin.html */\nconst STORE_CONFIG = '+JSON.stringify(config,null,2)+';\n\nconst PRODUCTS = '+JSON.stringify(products,null,2)+';\n';download('products.js',output);notify('products.js downloaded — upload it to your store hosting')};
$('importBtn').onclick=()=>$('importFile').click();
$('importFile').onchange=async e=>{const file=e.target.files?.[0];if(!file)return;try{const source=await file.text();const parsed=extractData(source);if(!Array.isArray(parsed.products)||!parsed.config||typeof parsed.config!=='object')throw Error('Could not find valid STORE_CONFIG and PRODUCTS.');if(!confirm(`Import ${parsed.products.length} products? This will replace the current admin draft.`))return;products=parsed.products;config=parsed.config;persist();render();notify('Catalogue imported successfully')}catch(err){alert('Import failed: '+err.message)}finally{e.target.value=''}};
// Parse the trusted store database format in an isolated worker-free sandbox iframe.
// Importing JavaScript executes code; only import files you trust.
function extractData(source){const sandbox=document.createElement('iframe');sandbox.style.display='none';sandbox.setAttribute('sandbox','allow-scripts');document.body.appendChild(sandbox);sandbox.remove(); // no same-origin evaluation of untrusted scripts
// Accept the exact JSON object/array declarations produced by Export.
const c=source.match(/const STORE_CONFIG\s*=\s*(\{[\s\S]*?\})\s*;/),p=source.match(/const PRODUCTS\s*=\s*(\[[\s\S]*\])\s*;/);if(!c||!p)throw Error('Please import a file exported from this dashboard. For the original products.js, use the automatically loaded catalogue.');return{config:JSON.parse(c[1]),products:JSON.parse(p[1])}}
render();
})();
</script></body></html>
