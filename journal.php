<?php
session_start();

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "testdb";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { die("Connection failed: " . $conn->connect_error); }

// Ensure required tables exist
$conn->query("CREATE TABLE IF NOT EXISTS master_groups (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL) ENGINE=InnoDB");
$conn->query("CREATE TABLE IF NOT EXISTS groups (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, master_group_id INT UNSIGNED NULL, parent_group_id INT UNSIGNED NULL) ENGINE=InnoDB");
$conn->query("CREATE TABLE IF NOT EXISTS ledgers (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, master_group_id INT UNSIGNED NULL, group_id INT UNSIGNED NULL) ENGINE=InnoDB");
$conn->query("CREATE TABLE IF NOT EXISTS `compound_journal` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `sn` varchar(50) DEFAULT NULL,
  `nepali_date` varchar(20) DEFAULT NULL,
  `english_date` date DEFAULT NULL,
  `particulars` text DEFAULT NULL,
  `debit_ledger` varchar(100) DEFAULT NULL,
  `credit_ledger` varchar(100) DEFAULT NULL,
  `debit_amount` decimal(12,2) DEFAULT 0.00,
  `credit_amount` decimal(12,2) DEFAULT 0.00,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB;");
// We assume ad_bs_dates table is already created as per Step 1.

// Fetch data for dropdowns and autocomplete
$ledgers_result = $conn->query("SELECT name FROM ledgers ORDER BY name ASC");
$ledgers = [];
while($row = $ledgers_result->fetch_assoc()){ $ledgers[] = $row['name']; }

$master_groups_result = $conn->query("SELECT id, name FROM master_groups ORDER BY name ASC");
$master_groups = [];
while($row = $master_groups_result->fetch_assoc()){ $master_groups[] = $row; }

$groups_result = $conn->query("SELECT id, name FROM groups ORDER BY name ASC");
$groups_for_js = [];
while($row = $groups_result->fetch_assoc()){ $groups_for_js[] = $row; }

// Check for the success message from the session after a redirect.
$success_message = '';
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']); // Clear it so it doesn't show again.
}

// 🔑 NEW: AJAX Handler for date conversion
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == 'convert_date') {
    header('Content-Type: application/json');
    $response = ['status' => 'error', 'message' => 'Invalid date or type.'];

    $date_type = $_POST['date_type'] ?? '';
    $date_value = $_POST['date_value'] ?? '';

    if (!empty($date_value)) {
        if ($date_type === 'ad') {
            $stmt = $conn->prepare("SELECT bs_date FROM ad_bs_dates WHERE ad_date = ?");
            $stmt->bind_param("s", $date_value);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                $response = ['status' => 'success', 'converted_date' => $row['bs_date']];
            } else {
                $response['message'] = 'Nepali date not found for the given English date.';
            }
        } elseif ($date_type === 'bs') {
            $stmt = $conn->prepare("SELECT ad_date FROM ad_bs_dates WHERE bs_date = ?");
            $stmt->bind_param("s", $date_value);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                $response = ['status' => 'success', 'converted_date' => $row['ad_date']];
            } else {
                $response['message'] = 'English date not found for the given Nepali date.';
            }
        }
    }
    echo json_encode($response);
    exit;
}

// AJAX Handler for adding a new ledger
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == 'save_ledger') {
    header('Content-Type: application/json');
    $name = $conn->real_escape_string($_POST['ledger_name']);
    $parentType = $_POST['ledger_parent_type'] ?? '';
    $response = ['status' => 'error', 'message' => 'An unknown error occurred.'];

    if (empty($name) || empty($parentType)) {
        $response['message'] = 'Ledger name and parent selection are required.';
        echo json_encode($response); exit;
    }

    $check = $conn->query("SELECT id FROM ledgers WHERE name='$name'");
    if ($check->num_rows > 0) {
        $response['message'] = "Ledger with name '$name' already exists.";
        echo json_encode($response); exit;
    }

    if ($parentType == "master") {
        $mid = intval($_POST['ledger_master_group_id']);
        if ($conn->query("INSERT INTO ledgers (name, master_group_id) VALUES ('$name', $mid)")) {
             $response = ['status' => 'success', 'name' => $name];
        } else { $response['message'] = "DB Error: " . $conn->error; }
    } else if ($parentType == "group") {
        $gid = intval($_POST['ledger_group_id']);
        if ($gid > 0) {
            if ($conn->query("INSERT INTO ledgers (name, group_id) VALUES ('$name', $gid)")) {
                $response = ['status' => 'success', 'name' => $name];
            } else { $response['message'] = "DB Error: " . $conn->error; }
        } else { $response['message'] = "Please select a valid group from the list."; }
    }

    echo json_encode($response);
    exit;
}

// Main form submission for Journal Entry
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['save'])) {
    $sn = $_POST['sn']; $nepali_date = $_POST['nepali_date']; $english_date = $_POST['english_date'];
    $particulars = $_POST['particulars']; $rows = $_POST['rows'] ?? []; $narration = $_POST['narration'] ?? '';

    foreach ($rows as &$row) {
        $row['type']   = $row['type'] ?? 'Dr';
        $row['ledger'] = trim($row['ledger'] ?? '');
        $row['debit']  = isset($row['debit']) && $row['debit'] !== '' ? floatval($row['debit']) : 0;
        $row['credit'] = isset($row['credit']) && $row['credit'] !== '' ? floatval($row['credit']) : 0;
    }
    unset($row);

    $total_debit = array_sum(array_column($rows, 'debit'));
    $total_credit = array_sum(array_column($rows, 'credit'));

    if (round($total_debit, 2) != round($total_credit, 2)) {
        $error = "Error: Total Debit ($total_debit) and Total Credit ($total_credit) must be equal!";
    } else {
        $all_db_ledgers_res = $conn->query("SELECT name FROM ledgers");
        $valid_ledgers = [];
        while($lrow = $all_db_ledgers_res->fetch_assoc()){ $valid_ledgers[] = $lrow['name']; }

        $validation_passed = true;
        foreach($rows as $row){
            if (!empty($row['ledger']) && ($row['debit'] > 0 || $row['credit'] > 0)) {
                if (!in_array($row['ledger'], $valid_ledgers)) {
                    $error = "Error: The ledger '".htmlspecialchars($row['ledger'])."' does not exist. Please create it first.";
                    $validation_passed = false;
                    break;
                }
            }
        }

        if ($validation_passed) {
            foreach ($rows as $row) {
                if (!empty($row['ledger']) && ($row['debit'] > 0 || $row['credit'] > 0)) {
                    $sql = "INSERT INTO compound_journal (sn, nepali_date, english_date, particulars, debit_ledger, credit_ledger, debit_amount, credit_amount)
                            VALUES ('$sn','$nepali_date','$english_date','$particulars',
                                    '".($row['type']=='Dr' ? $conn->real_escape_string($row['ledger']):'')."',
                                    '".($row['type']=='Cr' ? $conn->real_escape_string($row['ledger']):'')."',
                                    '".$row['debit']."','".$row['credit']."')";
                    $conn->query($sql);
                }
            }
            $_SESSION['success_message'] = "Journal entry saved successfully!";
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Journal Entry</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@picocss/pico@1/css/pico.min.css">
<style>
/* Your existing CSS... */
body {
    font-family: "Segoe UI", Roboto, sans-serif;
    font-size: 16px;
    background: #eaf6fc;
    color: #0a3d91;
    margin: 0;
    padding: 0;
}
main {
    max-width: 900px;
    margin: 25px auto;
    padding: 20px;
    background: #ffffff;
    border-radius: 8px;
    box-shadow: 0 3px 8px rgba(0,0,0,0.08);
}
h2 {
    text-align: center;
    color: #08306b;
    margin-bottom: 10px;
    font-size: 2em;
}
hgroup p {
    text-align: center;
    color: #0b3d91;
    font-size: 1.1em;
    margin-bottom: 20px;
}
form {
    background: #f9fcff;
    border: 1px solid #cfe7f7;
    border-radius: 6px;
    padding: 15px;
    margin-bottom: 15px;
}
label { font-size: 1em;
    font-size: 1em;
    color: #0a3d91;
    font-weight: 500; }

input, select, textarea {
    width: 105%;
    padding: 4px 8px;
    font-size: 1em;
    border: 1px solid #5ba9e5;
    border-radius: 4px;
    background: #ffffff;
    color: #0a3d91;
    box-sizing: border-box;
    height: 36px;
    font-weight: 500;
}
td,th{
    font-size: 1em;
    border: 1px solid #5ba9e5;
    border-radius: 4px;
    background: #ffffff;
    color: #0a3d91;
    box-sizing: border-box;
    font-weight: 500;
}
textarea { height: 70px; }
table { font-size: 1em; }
th, td { padding: 8px 10px; }
button { font-size: 1em; }
.plus-btn, .delete-btn {
    background: #08306b;
    color: white;
    border-radius: 50%;
    width: 28px;
    height: 28px;
    text-align: center;
    line-height: 28px;
    padding: 0;
    font-weight: bold;
    font-size: 1.2em;
    cursor: pointer;
}
.delete-btn { background: #e74c3c; font-size: 1.5em; line-height: 24px; }
.suggestions-box {
    display: none;
    position: absolute;
    border: 1px solid #ccc;
    background-color: white;
    z-index: 100;
    max-height: 200px;
    overflow-y: auto;
    width: inherit; /* inherit width from parent td */
}
td[data-suggestion-container] { position: relative; }
.suggestion-item, .create-new-item {
    padding: 8px 12px;
    cursor: pointer;
}
.suggestion-item:hover { background-color: #f0f0f0; }
.create-new-item { color: #007bff; font-style: italic; }

/* CSS for the new success popup */
#success-popup {
    visibility: hidden; /* Start hidden */
    position: fixed;
    top: 20px;
    right: 20px;
    background-color: #28a745;
    color: white;
    padding: 15px 25px;
    border-radius: 8px;
    box-shadow: 0 4px 10px rgba(0,0,0,0.15);
    z-index: 1000;
    opacity: 0;
    transform: translateX(20px);
    transition: all 0.4s ease-in-out;
    font-size: 1.1em;
    display: flex;
    align-items: center;
    gap: 10px;
}
#success-popup.show {
    visibility: visible;
    opacity: 1;
    transform: translateX(0);
}
</style>
</head>
<body>

<dialog id="ledgerModal">
    <article>
        <header>
            <a href="#close" aria-label="Close" class="close" onclick="closeModal()"></a>
            <h3>Create New Ledger</h3>
        </header>
        <form id="newLedgerForm" onsubmit="return false;">
            <label>Ledger Name: <input type="text" name="ledger_name" required></label>
            <label>Belongs To:
                <select name="ledger_parent_type" onchange="toggleLedgerParent(this.value)" required>
                    <option value="" selected>-- Select --</option><option value="master">Master Group</option><option value="group">Group</option>
                </select>
            </label>
            <div id="modal_ledger_master_select" style="display:none;">
                <label>Select Master Group:
                    <select name="ledger_master_group_id">
                        <?php foreach ($master_groups as $m) echo "<option value='{$m['id']}'>{$m['name']}</option>"; ?>
                    </select>
                </label>
            </div>
            <div id="modal_ledger_group_select" style="display:none;" data-suggestion-container>
                <label>Select Group:
                    <input type="text" name="ledger_group_name_search" onfocus="showGroupSuggestionsInModal(this)" oninput="showGroupSuggestionsInModal(this)" autocomplete="off" placeholder="Type to search groups...">
                    <input type="hidden" name="ledger_group_id">
                    <div class="suggestions-box"></div>
                </label>
            </div>
            <p id="modalError" style="color:#e74c3c; margin-top:0.5rem; font-size:0.8rem;"></p>
        <footer>
            <button type="button" class="secondary" onclick="closeModal()">Cancel</button>
            <button type="button" onclick="saveNewLedger()">Save Ledger</button>
        </footer>
        </form>
    </article>
</dialog>

<main class="container">
    <hgroup>
        <h2>Journal Entry</h2>
        <p>Enter debit and credit transactions for a new voucher.</p>
    </hgroup>
    
    <?php if (!empty($error)) echo "<article style='background-color: #f8d7da; color: #721c24; padding: 1rem; border-radius: 4px; margin-bottom: 1rem;'>$error</article>"; ?>

    <form method="post" id="journalForm">
        <div class="grid">
            <label>Voucher No: <input type="text" name="sn" value="<?= htmlspecialchars($_POST['sn'] ?? '') ?>" required></label>
            <!-- 🔑 CHANGE 1: Call new `convertDate` function with the type -->
            <label>Nepali Date: <input type="text" name="nepali_date" id="nepali_date_input" value="<?= htmlspecialchars($_POST['nepali_date'] ?? '') ?>" oninput="convertDate(this.value, 'bs')"></label>
            <!-- 🔑 CHANGE 2: Call new `convertDate` function with the type -->
            <label>English Date: <input type="date" name="english_date" id="english_date_input" value="<?= htmlspecialchars($_POST['english_date'] ?? '') ?>" oninput="convertDate(this.value, 'ad')"></label>
        </div>
        <label>Particulars: <input type="text" name="particulars" value="<?= htmlspecialchars($_POST['particulars'] ?? '') ?>"></label>

        <table>
            <thead>
                <tr>
                    <th style="width:10%">Type</th><th>Ledger</th><th style="width:15%">Debit</th><th style="width:15%">Credit</th>
                    <th style="width:5%"></th>
                </tr>
            </thead>
            <tbody>
                <?php
                $rows = $_POST['rows'] ?? [['type'=>'Dr','ledger'=>'','debit'=>'','credit'=>''], ['type'=>'Cr','ledger'=>'','debit'=>'','credit'=>'']];
                foreach($rows as $i=>$row){
                    $drSelected = ($row['type']=='Dr') ? 'selected':''; $crSelected = ($row['type']=='Cr') ? 'selected':'';
                    $debitDisabled = ($row['type']=='Cr') ? 'disabled':''; $creditDisabled = ($row['type']=='Dr') ? 'disabled':'';
                    $actionButton = ($i == 0) ? "<button type='button' class='plus-btn' onclick='addRow()'>+</button>" : "<button type='button' class='delete-btn' onclick='deleteRow(this)'>-</button>";
                    echo "<tr>
                        <td><select name='rows[$i][type]' onchange='updateRowType(this)'><option value='Dr' $drSelected>Dr</option><option value='Cr' $crSelected>Cr</option></select></td>
                        <td data-suggestion-container><input type='text' name='rows[$i][ledger]' value='".htmlspecialchars($row['ledger'])."' onfocus='showSuggestions(this)' oninput='showSuggestions(this)' autocomplete='off'><div class='suggestions-box'></div></td>
                        <td><input type='number' step='0.01' name='rows[$i][debit]' value='".htmlspecialchars($row['debit'])."' oninput='updateTotals()' $debitDisabled></td>
                        <td><input type='number' step='0.01' name='rows[$i][credit]' value='".htmlspecialchars($row['credit'])."' oninput='updateTotals()' $creditDisabled></td>
                        <td>$actionButton</td>
                    </tr>";
                }
                ?>
            </tbody>
            <tfoot><tr><td colspan="2" style="text-align:right">Total:</td><td id="totalDebit">0.00</td><td id="totalCredit">0.00</td><td></td></tr></tfoot>
        </table>

        <div class="grid two-column">
            <label>In words: <input type="text" id="inWords" readonly></label>
            <label>Narration: <input type="text" name="narration" value="<?= htmlspecialchars($_POST['narration'] ?? '') ?>"></label>
        </div>
        <button type="submit" name="save">Save Journal Entry</button>
    </form>
</main>

<div id="success-popup">
    </div>

<script>
// Your existing JS...
const allLedgers = <?= json_encode($ledgers) ?>;
const allGroups = <?= json_encode($groups_for_js) ?>;
let rowCount = document.querySelectorAll('table tbody tr').length;
let activeLedgerInput = null;
let activeSuggestionsBox = null;
const ledgerModal = document.getElementById('ledgerModal');
// ... rest of your JavaScript functions (showSuggestions, saveNewLedger, addRow, etc.)
// No changes are needed in your existing functions for this fix.
document.addEventListener('click', (e) => {
    if (activeSuggestionsBox && !e.target.closest('[data-suggestion-container]')) {
        activeSuggestionsBox.style.display = 'none';
    }
});
function showSuggestions(inputElement) {
    activeLedgerInput = inputElement;
    const container = inputElement.closest('td');
    activeSuggestionsBox = container.querySelector('.suggestions-box');
    activeSuggestionsBox.style.width = inputElement.offsetWidth + 'px'; // Match width
    const value = inputElement.value.toLowerCase().trim();
    
    activeSuggestionsBox.innerHTML = '';
    const filteredLedgers = allLedgers.filter(ledger => ledger.toLowerCase().includes(value));
    filteredLedgers.forEach(ledger => {
        const item = document.createElement('div');
        item.className = 'suggestion-item';
        item.textContent = ledger;
        item.onmousedown = () => { inputElement.value = ledger; activeSuggestionsBox.style.display = 'none'; };
        activeSuggestionsBox.appendChild(item);
    });

    const exactMatchFound = allLedgers.some(ledger => ledger.toLowerCase() === value);
    if (value && !exactMatchFound) {
        const createItem = document.createElement('div');
        createItem.className = 'create-new-item';
        createItem.innerHTML = `+ Create '<strong>${inputElement.value}</strong>'`;
        createItem.onmousedown = () => { activeSuggestionsBox.style.display = 'none'; openCreateLedgerModal(inputElement); };
        activeSuggestionsBox.appendChild(createItem);
    }
    
    activeSuggestionsBox.style.display = (activeSuggestionsBox.childElementCount > 0) ? 'block' : 'none';
}
function showGroupSuggestionsInModal(inputElement) {
    const container = inputElement.closest('[data-suggestion-container]');
    activeSuggestionsBox = container.querySelector('.suggestions-box');
    activeSuggestionsBox.style.width = inputElement.offsetWidth + 'px';
    const value = inputElement.value.toLowerCase();
    
    activeSuggestionsBox.innerHTML = '';
    if(!value) { activeSuggestionsBox.style.display = 'none'; return; }

    const filteredGroups = allGroups.filter(group => group.name.toLowerCase().includes(value));

    filteredGroups.forEach(group => {
        const item = document.createElement('div');
        item.className = 'suggestion-item';
        item.textContent = group.name;
        item.onmousedown = () => {
            container.querySelector('input[type=text]').value = group.name;
            container.querySelector('input[type=hidden]').value = group.id;
            activeSuggestionsBox.style.display = 'none';
        };
        activeSuggestionsBox.appendChild(item);
    });
    
    activeSuggestionsBox.style.display = (filteredGroups.length > 0) ? 'block' : 'none';
}
function openCreateLedgerModal(inputElement) {
    activeLedgerInput = inputElement;
    document.getElementById('modalError').innerText = '';
    const form = document.getElementById('newLedgerForm');
    form.reset();
    form.querySelector('input[name="ledger_name"]').value = inputElement.value;
    toggleLedgerParent('');
    ledgerModal.showModal();
}
function closeModal() { ledgerModal.close(); }
function toggleLedgerParent(type) {
    document.getElementById('modal_ledger_master_select').style.display = (type==="master") ? "block":"none";
    document.getElementById('modal_ledger_group_select').style.display = (type==="group") ? "block":"none";
}
function saveNewLedger() {
    const form = document.getElementById('newLedgerForm');
    const button = form.querySelector('button[onclick="saveNewLedger()"]');
    button.setAttribute('aria-busy', 'true');
    const formData = new FormData(form);
    formData.append('action', 'save_ledger');
    document.getElementById('modalError').innerText = '';

    fetch('journal.php', { method: 'POST', body: formData })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            const newLedgerName = data.name;
            if (!allLedgers.includes(newLedgerName)) { allLedgers.push(newLedgerName); }
            if (activeLedgerInput) { activeLedgerInput.value = newLedgerName; }
            closeModal();
        } else {
            document.getElementById('modalError').innerText = "Error: " + data.message;
        }
    })
    .catch(error => { document.getElementById('modalError').innerText = 'An unexpected network error.'; })
    .finally(() => { button.removeAttribute('aria-busy'); });
}
function addRow() {
    const tbody = document.querySelector("table tbody");
    const lastRowTypeSelect = tbody.querySelector('tr:last-child select[name$="[type]"]');
    const newType = (lastRowTypeSelect && lastRowTypeSelect.value === 'Dr') ? 'Cr' : 'Dr';
    const tr = document.createElement("tr");
    tr.innerHTML = `<td><select name="rows[${rowCount}][type]" onchange="updateRowType(this)"><option value="Dr">Dr</option><option value="Cr">Cr</option></select></td><td data-suggestion-container><input type="text" name="rows[${rowCount}][ledger]" onfocus="showSuggestions(this)" oninput="showSuggestions(this)" autocomplete="off"><div class="suggestions-box"></div></td><td><input type="number" step="0.01" name="rows[${rowCount}][debit]" oninput="updateTotals()"></td><td><input type="number" step="0.01" name="rows[${rowCount}][credit]" oninput="updateTotals()"></td><td><button type="button" class="delete-btn" onclick="deleteRow(this)">-</button></td>`;
    tbody.appendChild(tr);
    const newTypeSelect = tr.querySelector('select[name$="[type]"]');
    newTypeSelect.value = newType;
    updateRowType(newTypeSelect);
    rowCount++;
}
function updateRowType(sel){
    const tr = sel.closest('tr');
    const debitInput = tr.querySelector('input[name$="[debit]"]');
    const creditInput = tr.querySelector('input[name$="[credit]"]');
    if(sel.value === 'Dr'){ debitInput.disabled = false; creditInput.disabled = true; creditInput.value = ''; }
    else { debitInput.disabled = true; creditInput.disabled = false; debitInput.value = ''; }
    updateTotals();
}
function deleteRow(button) {
    const tr = button.closest('tr');
    tr.remove();
    updateTotals();
}
function updateTotals() {
    let debit = 0, credit = 0;
    document.querySelectorAll('input[name$="[debit]"]:not(:disabled)').forEach(i => debit += Number(i.value)||0);
    document.querySelectorAll('input[name$="[credit]"]:not(:disabled)').forEach(i => credit += Number(i.value)||0);
    document.getElementById('totalDebit').innerText = debit.toFixed(2);
    document.getElementById('totalCredit').innerText = credit.toFixed(2);
    document.getElementById('inWords').value = numberToWords(debit) + ' only';
}
function numberToWords(amount){ amount = Math.floor(amount); if(amount === 0) return 'Zero'; const ones = ['','One','Two','Three','Four','Five','Six','Seven','Eight','Nine','Ten','Eleven','Twelve','Thirteen','Fourteen','Fifteen','Sixteen','Seventeen','Eighteen','Nineteen']; const tens = ['','','Twenty','Thirty','Forty','Fifty','Sixty','Seventy','Eighty','Ninety']; let word = ''; if(amount >= 10000000) { word += numberToWords(Math.floor(amount/10000000)) + ' Crore '; amount %= 10000000; } if(amount >= 100000) { word += numberToWords(Math.floor(amount/100000)) + ' Lakh '; amount %= 100000; } if(amount >= 100) { word += numberToWords(Math.floor(amount/100)) + ' Hundred '; amount %= 100; } if(amount >= 20) { word += tens[Math.floor(amount/10)] + ' '; amount %= 10; } if(amount > 0) { word += ones[amount] + ' '; } return word.trim(); }
// 🔑 NEW: Server-side date conversion function
async function convertDate(dateValue, dateType) {
    const nepaliInput = document.getElementById('nepali_date_input');
    const englishInput = document.getElementById('english_date_input');
    
    // Clear the corresponding input field if the other is empty
    if (!dateValue) {
        if (dateType === 'ad') {
            nepaliInput.value = '';
        } else {
            englishInput.value = '';
        }
        return;
    }

    const formData = new FormData();
    formData.append('action', 'convert_date');
    formData.append('date_type', dateType);
    formData.append('date_value', dateValue);

    try {
        const response = await fetch('journal.php', { method: 'POST', body: formData });
        const data = await response.json();
        
        if (data.status === 'success') {
            if (dateType === 'ad') {
                nepaliInput.value = data.converted_date;
            } else {
                englishInput.value = data.converted_date;
            }
        } else {
            // Optional: show a message if a date is not in the lookup table
            console.error('Conversion failed:', data.message);
            // Clear the field if conversion fails
            if (dateType === 'ad') {
                nepaliInput.value = '';
            } else {
                englishInput.value = '';
            }
        }
    } catch (error) {
        console.error('Network or server error:', error);
        if (dateType === 'ad') {
            nepaliInput.value = '';
        } else {
            englishInput.value = '';
        }
    }
}

document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('table tbody select[name$="[type]"]').forEach(sel => updateRowType(sel));
    updateTotals();

    const successMessage = "<?= $success_message ?>";
    if (successMessage) {
        const popup = document.getElementById('success-popup');
        popup.innerHTML = `<span>✅</span> ${successMessage}`;
        popup.classList.add('show');
        setTimeout(() => { popup.classList.remove('show'); }, 3000);
    }
});
</script>

</body>
</html>
