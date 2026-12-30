
<?php
session_start();
require_once 'config.php';
require_once 'configmenu.php';

if (!isset($_SESSION['admin_name'])) {
 echo "<h2>Access Denied!</h2>";
 echo"<p> you must <a href= 'login.php'>login</a> as admin to view this page. </p>";
 exit();
}
$admin_name = $_SESSION['admin_name'];
$msg ="";
//User Section

$user_query = "SELECT id, name, email, phone_number,address, user_type FRoM user_form";
$user_result = mysqli_query($conn, $user_query);
if(!$user_result) {
  die("Error fetching user:".mysqli_error($conn));
}
//Menu Section
$menu_result = mysqli_query($conn2, "SELECT * FROM menu_items ORDER BY category, name");
if (!$menu_result) die("Error fetching menu items: ".mysqli_error($conn2));

//add nem item
if($_SERVER["REQUEST_METHOD"]== "POST" && isset($_POST['add_item'])) {
  $name = mysqli_real_escape_string($conn2, $_POST['name']);
  $category = mysqli_real_escape_string($conn2, $_POST['category']);
  $price = (float) $_POST['price'];
   $image= mysqli_real_escape_string($conn2, $_POST['image']);
   $details = mysqli_real_escape_string($conn2, $_POST['details']);

   $insert_sql ="INSERT INTO menu_items(name, category, price, image, details) 
   VALUES ('$name','$category','$price','$image','$details')";
   $msg =mysqli_query($conn2, $insert_sql)? "Menu item added succesfully!": "Error: ".mysqli_error($conn2);
}
//delete menu item
if(isset($_GET['delete_id'])) {
  $id = (int)$_GET ['delete_id'];
  $delete_sql = "DELETE FROM menu_items WHERE id = $id";
 $msg =mysqli_query($conn2,$delete_sql)?"Menu item deleted sucessfully!" :"Error: ".mysqli_error($conn2);
}
//edit menu item
$edit_item = null;
if(isset($_GET['edit_id'])) {
  $edit_id = (int) $_GET['edit_id'];
  $edit_result = mysqli_query($conn2, "SELECT * FROM menu_items WHERE id =$edit_id");
  $edit_item = mysqli_fetch_assoc($edit_result);
}
//Update mernu item
if($_SERVER["REQUEST_METHOD"]== "POST" && isset($_POST['update_item'])){
  $id = (int) $_POST['id'];
  $name = mysqli_real_escape_string($conn2, $_POST['name']);
  $category = mysqli_real_escape_string($conn2, $_POST['category']);
  $price = (float) $_POST['price'];
   $image= mysqli_real_escape_string($conn2, $_POST['image']);
   $details = mysqli_real_escape_string($conn2, $_POST['details']);

   $update_sql ="UPDATE  menu_items SET name='$name', category='$category', price=$price, image='$image' ,details='$details' WHERE id=$id";
  $msg =mysqli_query($conn2, $update_sql)?"Menu item updated successfully!": "Error:" .mysqli_error($conn2);
}
$menu_result = mysqli_query($conn2, "SELECT * FROM menu_items ORDER BY category, name");

$staff_result = mysqli_query($conn2, "SELECT * FROM staff ORDER BY staff_id");
if (!$staff_result) die("Error fetching staff: ".mysqli_error($conn2));

//Add staff
if($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_staff'])){
  $name = mysqli_real_escape_string($conn2, $_POST['name']);
  $email = mysqli_real_escape_string($conn2, $_POST['email']);
  $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
  $address = mysqli_real_escape_string($conn2, $_POST['address']);
  $contact_no = mysqli_real_escape_string($conn2, $_POST['contact_no']);
  $role = mysqli_real_escape_string($conn2, $_POST['role']);

  mysqli_query($conn , "INSERT INTO user_form(name, email, password, user_type, address, phone_number) VALUES('$name','$email','$password','staff','$address','$contact_no')");

  $insert_staff = "INSERT INTO staff (staff_name, address, contact_no, staff_role)
                  VALUES ('$name','$address','$contact_no','$role')";
   $msg = mysqli_query($conn2, $insert_staff) ? "Staff added successfully!" :"Error: " . mysqli_error($conn2);              
}
//delete staff
if(isset ($_GET['delete_staff'])){
  $id = (int) $_GET ['delete_staff'];
  $delete_staff = "DELETE FROM staff WHERE staff_id = $id";
  $msg = mysqli_query($conn2, $delete_staff) ? "Staff deletes successfully!" :"Error: " . mysqli_error($conn2);    
}

//--ORDERS SECTION--//
$order_query = "
SELECT o.order_id, o.user_name, o.total_bill, o.order_time,o.table_number, i.item_name, i.quantity, i.price, i.total
FROM orders o
JOIN order_items i ON o.order_id = i.order_id
ORDER BY o.order_time DESC
";
$order_result = mysqli_query($conn2, $order_query);
if(!$order_result)die ("Error fetching orders:" . mysqli_error($conn2));

$grouped_orders =[];
while($row = mysqli_fetch_assoc($order_result)){
  $order_id = $row['order_id'];

  if(!isset ($grouped_orders[$order_id])){
    $grouped_orders[$order_id] =[
    'order_id' => $order_id,
    'user_name' => $row ['user_name'],
    'order_time' => $row ['order_time'],
    'table_number' => $row ['table_number'],
    'items' => [],//Array to hold all items for this order
    'total_bill' => 0
  ];
}

$grouped_orders[$order_id]['items'][] = [
  'item_name' => $row ['item_name'],
  'quantity' => $row ['quantity'],
  'price' => $row['price'],
  'total' => $row ['total']
];
$grouped_orders [$order_id]['total_bill'] +=(float)$row['total'];;
}
// table management
$tables_result = mysqli_query($conn2, "SELECT * FROM tables ORDER BY table_number");
//free table
if(isset($_GET['free_table'])){
  $table_number = (int)$_GET['free_table'];
  mysqli_query($conn2, "UPDATE tables SET status = 'Available' WHERE table_number = $table_number");
  $_SESSION['msg'] = "Table $table_number is now available.";
  header("Location: adminpage.php?section=tables");
  exit();

}
//occupy table
if(isset($_GET['occupy_table'])){
  $table_number = (int)$_GET['occupy_table'];
  mysqli_query($conn2,"UPDATE tables SET status = 'Occupied' WHERE table_number = $table_number");
   $_SESSION['msg'] = "Table $table_number is now occupied.";
  header("Location: adminpage.php?section=tables");
  exit();
}
// Add new table
if($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_table'])){
    $table_number = (int)$_POST['table_number'];
    $capacity = (int)$_POST['capacity'];
    $insert_table = "INSERT INTO tables(table_number, capacity) VALUES($table_number, $capacity)";
    $msg = mysqli_query($conn2, $insert_table) ? "Table $table_number added successfully." : "Error: ".mysqli_error($conn2);
}
// ORDERS 
$order_result = mysqli_query($conn2, "
SELECT o.order_id, o.user_name, o.order_time, o.table_number, o.payment_status,
       i.id AS item_id, i.item_name, i.quantity, i.price, i.total, i.status, i.suggestion
FROM orders o
JOIN order_items i ON o.order_id = i.order_id
ORDER BY o.order_time DESC, o.order_id, i.id
");

$grouped_orders = [];
while ($row = mysqli_fetch_assoc($order_result)) {
    $order_id = $row['order_id'];
    if (!isset($grouped_orders[$order_id])) {
        $grouped_orders[$order_id] = [
            'order_id' => $order_id,
            'user_name' => $row['user_name'],
            'order_time' => $row['order_time'],
            'table_number' => $row['table_number'],
            'payment_status' => $row['payment_status'], // Add payment status
            'items' => [],
            'total_bill' => 0
        ];
    }
    $grouped_orders[$order_id]['items'][] = [
        'id' => $row['item_id'],
        'item_name' => $row['item_name'],
        'quantity' => $row['quantity'],
        'price' => $row['price'],
        'total' => $row['total'],
        'status' => $row['status'],
        'suggestion' => $row['suggestion']
    ];
    $grouped_orders[$order_id]['total_bill'] += (float)$row['total'];
}

// ITEM ACCEPT / DENY 
if (isset($_GET['accept_item'])) {
    $item_id = (int)$_GET['accept_item'];
    mysqli_query($conn2, "UPDATE order_items SET status='Accepted' WHERE id=$item_id");
    $_SESSION['msg'] = "Item $item_id accepted.";
    header("Location: adminpage.php?section=orders");
    exit();
}

if (isset($_GET['deny_item'])) {
    $item_id = (int)$_GET['deny_item'];
    mysqli_query($conn2, "UPDATE order_items SET status='Denied' WHERE id=$item_id");
    $_SESSION['msg'] = "Item $item_id denied.";
    header("Location: adminpage.php?section=orders");
    exit();
}

if (isset($_GET['suggest_item']) && isset($_GET['alt_item'])) {
    $item_id = (int)$_GET['suggest_item'];
    $alt_item = mysqli_real_escape_string($conn2, $_GET['alt_item']);
    mysqli_query($conn2, "UPDATE order_items SET suggestion='$alt_item' WHERE id=$item_id");
    $_SESSION['msg'] = "Suggested '$alt_item' for item $item_id.";
    header("Location: adminpage.php?section=orders");
    exit();
}
?>
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin page</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
  <div class="container">
  <div class="content">

  <h3>Hi, <span>admin</span></h3>
  <h1> welcome <span><?php echo htmlspecialchars($admin_name); ?></span></h1>
  <p> This is an admin page </p>
  <?php if($msg): ?>
    <div class = "message"><?php echo $msg; ?></div>
    <?php endif; ?>

    <!--Navigattion icons-->
    <div class="admin-nav">
      <button class="nav-btn" data-section="users">User information</button>
      <button class="nav-btn" data-section="menu">Menu item</button>
      <button class="nav-btn" data-section="orders">Order received</button>
      <button class="nav-btn" data-section="staff">Staff</button>
        <button class="nav-btn" data-section="tables">Tables</button>


         <a href="Register.php" class="btn">Register user</a>
          <a href="logout.php" class="btn">logout</a>
    </div>
    <!-- USERS TABLE-->
     <div id="users" class="section active">
  <h2>All Users</h2>
  <table >
    <thead>
      <tr>
        <th>ID</th><th>Name</th><th>Email</th><th>phone </th><th>Address</th><th>User type</th></tr>
    </thead>
  <tbody>
    <?php
    while($user = mysqli_fetch_assoc($user_result)): ?>
      <tr>
          <td><?php echo htmlspecialchars($user['id']); ?> </td>
           <td><?php echo htmlspecialchars($user['name']); ?> </td>
            <td><?php echo htmlspecialchars($user['email']); ?> </td>
             <td><?php echo htmlspecialchars($user['phone_number']); ?> </td>
              <td><?php echo htmlspecialchars($user['address']); ?> </td>
              <td><?php echo htmlspecialchars($user['user_type']); ?> </td>
      </tr>
      <?php endwhile; ?>

  </tbody> </table> </div>

  <!--Menu management-->
  <div id="menu" class="section" style="display:none;">
  <h2>Menu Items</h2>
  <table><thead>
    <tr>
      <th>ID</th><th>Name</th><th>Category</th><th>Price</th><th>Image</th><th>Details</th><th>Actions</th>
    </tr></thead>
    <tbody>
      <?php mysqli_data_seek($menu_result, 0); // Reset pointer ?>
        <?php while ($menu = mysqli_fetch_assoc($menu_result)): ?>
          <tr>
            <td><?php echo $menu['id']; ?></td>
            <td><?php echo htmlspecialchars($menu['name']); ?></td>
            <td><?php echo htmlspecialchars($menu['category']); ?></td>
            <td><?php echo $menu['price']; ?></td>
            <td><img src="<?php echo htmlspecialchars($menu['image']); ?>" alt=""></td>
            <td><?php echo htmlspecialchars($menu['details']); ?></td>
            <td>
              <a class="btn" href="?edit_id= <?php echo $menu['id']; ?>">edit</a>
              <a class="btn" href="?delete_id= <?php echo $menu['id']; ?>"onclick="return confirm('Delete this item?')">Delete</a>
            </td>
          </tr>
          <?php endwhile; ?>
      </tbody>
  </table>

  <!--ADD/ EDIT form-->
 <h2><?php echo $edit_item ? "Edit menu item" :" Add New menu item"; ?></h2>
 <form class ="menu-form" method="post">
  <input type="hidden" name="id" value="<?php echo $edit_item['id']?? ''; ?>">
  <input type="text" name="name"placeholder="Item name" value="<?php echo $edit_item['name'] ?? ''; ?>"required><br>
  <input type="text" name="category"placeholder="Category" value="<?php echo $edit_item['category'] ?? ''; ?>"required><br>
  <input type="number" name="price"placeholder="Price" value="<?php echo $edit_item['price'] ?? ''; ?>"required><br>
  <input type="text" name="image"placeholder="Image Filename" value="<?php echo $edit_item['image'] ?? ''; ?>"required><br>
  <textarea name="details" placeholder="Product details"><?php echo $edit_item['details'] ?? ''; ?></textarea><br>
  <?php if($edit_item): ?>
    <button type="submit" name="update_item">Update Item</button>
    <a class="btn" href="adminpage.php">Cancel</a>
    <?php else: ?>
      <button type="submit" name="add_item">Add Item</button>
      <?php endif; ?>
  </form>
</div>
  <!--staff-->
  <div id ="staff" class= "section" style="display:none;">
    <h2>Staff List</h2>
    <table>
      <thead><tr><th>ID</th><th>Name</th><th>Address</th><th>Contact</th><th>Role</th><th>Actions</th></tr></thead>
      <tbody>
        <?php while($staff = mysqli_fetch_assoc($staff_result)):?>
          <tr>
            <td><?php echo $staff['staff_id']; ?></td>
            <td><?php echo htmlspecialchars($staff['staff_name']); ?></td>
            <td><?php echo htmlspecialchars($staff['address']); ?></td>
            <td><?php echo htmlspecialchars($staff['contact_no']); ?></td>
            <td><?php echo htmlspecialchars($staff['staff_role']); ?></td>
            <td><a class="btn" href="?delete_staff=<?php echo $staff['staff_id']; ?>" onclick="return confirm('Delete this staff?')">Delete</a></td>
          </tr>
          <?php endwhile; ?> 
      </tbody>
    </table>

    <h3>Add New Staff</h3>
    <form method="post">
      <input type="text" name="name" placeholder="Name" required><br>
      <input type="email" name="email" placeholder="Email" required><br>
      <input type="password" name="password" placeholder="Password" required><br>
      <input type="text" name="address" placeholder="Address" required><br>
      <input type="text" name="contact_no" placeholder="Contact no" required><br>
      <input type="text" name="role" placeholder="Role" required><br>
      <button type="submit" name="add_staff">Add staff</button>
    </form>
  </div>
  <!--ORDERS TABLE-->
  <div id="orders" class="section" style="display:none;">
  <h2> Received orders</h2>
  <table>
    <thead>
      <tr>
        <th>Order Id</th><th>User</th><th>Item</th><th>quantity</th><th>Price</th><th>Total</th><th>Status/Actions</th><th>Order Time</th><th>Bill</th>
      </tr>
    </thead>
    <tbody>
    <?php 
      $all_menu_items = [];
      $menu_all_result = mysqli_query($conn2, "SELECT name FROM menu_items ORDER BY category, name");
      while($row = mysqli_fetch_assoc($menu_all_result)) {
          $all_menu_items[] = $row['name'];
      }
      foreach ($grouped_orders as $order): 
        $item_count = count($order['items']);
        $is_first_item = true;
      ?>
       
        <?php foreach ($order['items'] as $item): ?>
          <tr>
            <?php if ($is_first_item): ?>
              <td rowspan = "<?php echo $item_count; ?>"><?php echo $order ['order_id']; ?></td>
              <td rowspan = "<?php echo $item_count; ?>"><?php echo htmlspecialchars($order['user_name']); ?></td>
              <?php endif; ?>
              <td><?php echo htmlspecialchars($item['item_name']); ?></td>
            <td><?php echo $item['quantity']; ?></td>
            <td><?php echo number_format($item['price'],2); ?></td>
            <td><?php echo number_format($item['total'],2); ?></td>
            <!--Status/Action-->

              <td>
                <?php if ($item['status'] == 'Pending'): ?>
                <a class="btn" href="?accept_item=<?php echo $item['id']; ?>">Accept</a>
                <a class="btn" href="?deny_item=<?php echo $item['id']; ?>">Deny</a>
                <?php elseif ($item['status'] == 'Accepted'): ?>
                  <span style="color:green;">Accepted</span>
                  <?php elseif ($item['status'] == 'Denied'): ?>
                    <span style="color:red:">Sorry it is not available</span><br>
                    <a class="btn" href="?accept_item=<?php echo $item['id']; ?>">Accept Anyway</a>
              <?php endif; ?>
            </td>

            <?php if($is_first_item): ?>
              <td rowspan = "<?php echo $item_count; ?>"><?php echo $order['order_time']; ?></td>
              <td rowspan ="<?php echo $item_count; ?>">
                 <!-- Total Bill -->
                 <?php echo number_format($order['total_bill'],2); ?><br><br>

                 <!-- Payment Status -->
                 <?php if(!empty($order['payment_status'])): ?>
                   <span style="font-weight:bold; color: <?php echo ($order['payment_status'] == 'Paid') ? 'green' : 'orange'; ?>">
                      <?php echo htmlspecialchars($order['payment_status']); ?>
                   </span><br>
                 <?php endif; ?>

                 <!-- Print Bill Button -->
                 <a class= "btn" href="billing.php?order_id=<?php echo $order['order_id']; ?>" target="_blank">print Bill</a><br><br>
              </td>
            
              <?php endif; ?>
            </tr>
            <?php $is_first_item = false; ?>
            <?php endforeach; ?>
             
              <!--Border after each order-->
              <tr class ="order-separator"><td colspan="9">&nbsp;</td></tr>
               <?php endforeach; ?>
    </tbody>
  </table>
  </div>
              <!--Table management-->
              <div id="tables" class="section" style="display:none;">
                <h2>Table management</h2>
                <table>
                  <thead><tr>
                    <th>Table Number</th><th>Capacity</th><th>Status</th><th>Actions</th>
                  </tr></thead>
                  <tbody>
                    <?php mysqli_data_seek($tables_result, 0); ?>
                    <?php while ($table = mysqli_fetch_assoc($tables_result)): ?>
                      <tr>
                        <td><?php echo $table['table_number']; ?></td>
                         <td><?php echo $table['capacity']; ?></td>
                        <td><?php echo $table['status']; ?></td>
                      <td>
                        <?php if($table['status']=='Occupied'): ?>
                          <a class="btn" href="?free_table=<?php echo $table['table_number']; ?>" onclick="return confirm('Free this table?')">Free</a>
                          <?php else: ?>
                          <a class="btn" href="?occupy_table=<?php echo $table['table_number']; ?>" onclick="return confirm('Occupy this table?')">Occupy</a>
                          <?php endif; ?>     
                      </td>
                      </tr>
                      <?php endwhile; ?>
                  </tbody>
                </table>
                <h3>Add new table</h3>
                <form method="post">
                  <input type="number" name="table_number" placeholder="Table number" required><br>
                  <input type="number" name="capacity" placeholder="Capacity" value=" " required><br>
                  <button type="submit" name="add_table"> add-table</button>

                </form>
              </div>
  </div> 
  </div>
  <script>
    const navButtons = document.querySelectorAll('.nav-btn');
    function showSection(id, event){
      document.querySelectorAll('.section').forEach(sec => sec.style.display = 'none');
     const sec = document.getElementById(id);
     if(sec) sec.style.display = 'block';

     navButtons.forEach(btn => btn.classList.remove('active'));
         const activeBtn = document.querySelector(`.nav-btn[data-section="${id}"]`);

      if(event) event.target.classList.add('active');

      localStorage.setItem('lastSection', id);
    }
    navButtons.forEach(btn => {
      btn.addEventListener('click', (e) =>{
        const sectionId = btn.getAttribute('data-section');
        showSection(sectionId, e);
      });
    });
    window.addEventListener('DOMContentLoaded', () =>{
    const lastSection = localStorage.getItem('lastSection') || 'users';
      showSection(lastSection);

    });
  </script> 
</body>
</html>
