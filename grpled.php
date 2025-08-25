<?php
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "testdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Connection failed: " . $conn->connect_error); }

// --- Create tables if they don't exist ---
$conn->query("CREATE TABLE IF NOT EXISTS master_groups (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL UNIQUE) ENGINE=InnoDB");
$conn->query("CREATE TABLE IF NOT EXISTS groups (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL UNIQUE, master_group_id INT UNSIGNED NULL, parent_group_id INT UNSIGNED NULL) ENGINE=InnoDB");
$conn->query("CREATE TABLE IF NOT EXISTS ledgers (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL UNIQUE, master_group_id INT UNSIGNED NULL, group_id INT UNSIGNED NULL) ENGINE=InnoDB");

// --- Data Handling ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST['save_master_group'])) {
        $name = $conn->real_escape_string($_POST['name']);
        if(!empty($name)) $conn->query("INSERT INTO master_groups (name) VALUES ('$name')");
    } elseif (isset($_POST['save_group'])) {
        $name = $conn->real_escape_string($_POST['name']);
        $parentType = $_POST['parent_type'];
        if(!empty($name)){
            if($parentType == "master") {
                $mid = intval($_POST['master_group_id']);
                $conn->query("INSERT INTO groups (name, master_group_id) VALUES ('$name', $mid)");
            } else {
                $pid = intval($_POST['parent_group_id']);
                $conn->query("INSERT INTO groups (name, parent_group_id) VALUES ('$name', $pid)");
            }
        }
    } elseif (isset($_POST['save_ledger'])) {
        $name = $conn->real_escape_string($_POST['name']);
        $parentType = $_POST['parent_type'];
        if(!empty($name)){
            if($parentType == "master") {
                $mid = intval($_POST['master_group_id']);
                $conn->query("INSERT INTO ledgers (name, master_group_id) VALUES ('$name', $mid)");
            } else {
                $gid = intval($_POST['group_id']);
                $conn->query("INSERT INTO ledgers (name, group_id) VALUES ('$name', $gid)");
            }
        }
    }
    header("Location: ".$_SERVER['PHP_SELF']);
    exit();
}

// Fetch existing data for display and forms
$master_groups_res = $conn->query("SELECT id, name FROM master_groups");
$groups_res = $conn->query("SELECT id, name FROM groups");
$ledgers_res = $conn->query("SELECT id, name FROM ledgers");

?>

<!DOCTYPE html>
<html>
<head>
    <title>Group and Ledger Management</title>
    <style>
        body { font-family: sans-serif; }
        .container { display: flex; justify-content: space-around; }
        .box { border: 1px solid #ccc; padding: 15px; width: 30%; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        form { margin-top: 20px; }
        input[type=text], select { width: 100%; padding: 8px; margin-bottom: 10px; box-sizing: border-box; }
        button { padding: 10px 15px; background-color: #28a745; color: white; border: none; cursor: pointer; }
        button:hover { background-color: #218838; }
    </style>
</head>
<body>

<div class="container">
    <div class="box">
        <h3>Master Groups</h3>
        <table>
            <?php while($row = $master_groups_res->fetch_assoc()) echo "<tr><td>{$row['name']}</td></tr>"; ?>
        </table>
        <form method="post">
            <h4>New Master Group</h4>
            <input type="text" name="name" required>
            <button type="submit" name="save_master_group">Save</button>
        </form>
    </div>

    <div class="box">
        <h3>Groups</h3>
        <table>
            <?php while($row = $groups_res->fetch_assoc()) echo "<tr><td>{$row['name']}</td></tr>"; ?>
        </table>
        <form method="post">
            <h4>New Group</h4>
            <input type="text" name="name" required>
            <select name="parent_type" onchange="toggleParentSelection(this)">
                <option value="master">Under Master Group</option>
                <option value="group">Under Group</option>
            </select>
            <div class="master-selection">
                <label>Select Master Group:</label><br>
                <select name="master_group_id">
                    <?php $master_groups_res->data_seek(0); while($row = $master_groups_res->fetch_assoc()) echo "<option value='{$row['id']}'>{$row['name']}</option>"; ?>
                </select>
            </div>
            <div style="display:none;" class="group-selection">
                <label>Select Parent Group:</label><br>
                <select name="parent_group_id">
                    <?php $groups_res->data_seek(0); while($row = $groups_res->fetch_assoc()) echo "<option value='{$row['id']}'>{$row['name']}</option>"; ?>
                </select>
            </div>
            <button type="submit" name="save_group">Save</button>
        </form>
    </div>

    <div class="box">
        <h3>Ledgers</h3>
        <table>
             <?php while($row = $ledgers_res->fetch_assoc()) echo "<tr><td>{$row['name']}</td></tr>"; ?>
        </table>
        <form method="post">
            <h4>New Ledger</h4>
            <input type="text" name="name" required>
            <select name="parent_type" onchange="toggleParentSelection(this)">
                <option value="master">Under Master Group</option>
                <option value="group">Under Group</option>
            </select>
            <div class="master-selection">
                <label>Select Master Group:</label><br>
                <select name="master_group_id">
                    <?php $master_groups_res->data_seek(0); while($row = $master_groups_res->fetch_assoc()) echo "<option value='{$row['id']}'>{$row['name']}</option>"; ?>
                </select>
            </div>
            <div style="display:none;" class="group-selection">
                <label>Select Group:</label><br>
                <select name="group_id">
                     <?php $groups_res->data_seek(0); while($row = $groups_res->fetch_assoc()) echo "<option value='{$row['id']}'>{$row['name']}</option>"; ?>
                </select>
            </div>
            <button type="submit" name="save_ledger">Save</button>
        </form>
    </div>
</div>

<script>
    function toggleParentSelection(selectElement) {
        const form = selectElement.closest('form');
        const masterSel = form.querySelector('.master-selection');
        const groupSel = form.querySelector('.group-selection');
        if (selectElement.value === 'master') {
            masterSel.style.display = 'block';
            groupSel.style.display = 'none';
        } else {
            masterSel.style.display = 'none';
            groupSel.style.display = 'block';
        }
    }
</script>

</body>
</html>