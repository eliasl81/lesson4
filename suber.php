
<?php
$conn = new mysqli('localhost', 'root', '', 'bank_lab5');

// إنشاء قاعدة البيانات والجداول إذا لم تكن موجودة
if ($conn->connect_error) {
    $conn = new mysqli('localhost', 'root', '');
    $conn->query("CREATE DATABASE IF NOT EXISTS bank_lab5");
    $conn->select_db("bank_lab5");
}

$conn->query("CREATE TABLE IF NOT EXISTS accounts (
    id INT PRIMARY KEY,
    name VARCHAR(50),
    balance DECIMAL(10,2)
)");


$conn->query("CREATE TABLE IF NOT EXISTS transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    from_acc INT,
    to_acc INT,
    amount DECIMAL(10,2),
    date TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// إعادة تعيين البيانات للتجربة (اختياري)
// $conn->query("DELETE FROM accounts");
// $conn->query("INSERT IGNORE INTO accounts (id, name, balance) VALUES (1, 'حمدي', 70000), (2, 'محمد', 60000), (3, 'جوهر', 50000)");

$message = "";

// 2. معالجة التحويل بأمان عالي
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $from = filter_var($_POST['from'], FILTER_VALIDATE_INT);
    $to = filter_var($_POST['to'], FILTER_VALIDATE_INT);
    $amount = filter_var($_POST['amount'], FILTER_VALIDATE_FLOAT);

    // التحقق من صحة المدخلات (مستوى الحماية 1: التحقق البرمجي)
    if (!$from || !$to || $amount <= 0) {
        $message = "<p style='color:red; background:#ffd4d4; padding:10px; border-radius:5px;'>❌ خطأ: يرجى إدخال مبالغ صحيحة واختيار الحسابات.</p>";
    } elseif ($from == $to) {
        $message = "<p style='color:orange; background:#fff3d4; padding:10px; border-radius:5px;'>⚠️ لا يمكن التحويل لنفس الحساب.</

p>";
    } else {
        // بدء العملية (Transaction)
        $conn->begin_transaction();

        try {
            // التحقق من الرصيد المتوفر (مستوى الحماية 2: رصيد كافي)
            $stmt = $conn->prepare("SELECT balance FROM accounts WHERE id = ?");
            $stmt->bind_param("i", $from);
            $stmt->execute();
            $result = $stmt->get_result();
            $account = $result->fetch_assoc();

            if (!$account || $account['balance'] < $amount) {
                throw new Exception("رصيد غير كافٍ لإتمام العملية!");
            }

            // تنفيذ عملية الخصم
            $stmtUpdateFrom = $conn->prepare("UPDATE accounts SET balance = balance - ? WHERE id = ?");
            $stmtUpdateFrom->bind_param("di", $amount, $from);
            $stmtUpdateFrom->execute();

            // تنفيذ عملية الإضافة
            $stmtUpdateTo = $conn->prepare("UPDATE accounts SET balance = balance + ? WHERE id = ?");
            $stmtUpdateTo->bind_param("di", $amount, $to);
            $stmtUpdateTo->execute();

            // تسجيل العملية في جدول الحركات
            $stmtLog = $conn->prepare("INSERT INTO transactions (from_acc, to_acc, amount) VALUES (?, ?, ?)");

            $stmtLog->bind_param("iid", $from, $to, $amount);
            $stmtLog->execute();

            // تأكيد العملية نهائياً
            $conn->commit();
            $message = "<p style='color:green; background:#d4ffd4; padding:10px; border-radius:5px;'>✅ تم التحويل بنجاح! تم خصم $amount ريال.</p>";

        } catch (Exception $e) {
            // التراجع عن كل العمليات في حال حدوث أي خطأ (Rollback)
            $conn->rollback();
            $message = "<p style='color:red; background:#ffd4d4; padding:10px; border-radius:5px;'>❌ فشل التحويل: " . $e->getMessage() . "</p>";
        }
    }

}

// 3. جلب البيانات للعرض
$accounts = $conn->query("SELECT * FROM accounts");
$transactions = $conn->query("SELECT t.*, a1.name as sender, a2.name as receiver 
                             FROM transactions t 
                             JOIN accounts a1 ON t.from_acc = a1.id 
                             JOIN accounts a2 ON t.to_acc = a2.id 
                             ORDER BY t.date DESC LIMIT 5");
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>نظام البنك الآمن</title>

    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; margin: 20px; background: #eef2f3; }
        .container { max-width: 700px; margin: auto; background: white; padding: 30px; border-radius: 15px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        h1 { color: #2c3e50; text-align: center; border-bottom: 2px solid #27ae60; padding-bottom: 10px; }
        form { background: #fdfdfd; padding: 20px; border: 1px solid #eee; border-radius: 10px; margin: 20px 0; }
        label { display: block; margin-top: 10px; font-weight: bold; }
        select, input { width: 100%; padding: 10px; margin: 8px 0; border: 1px solid #ccc; border-radius: 5px; box-sizing: border-box; }
        button { background: #27ae60; color: 

white; border: none; padding: 12px; width: 100%; border-radius: 5px; cursor: pointer; font-size: 16px; transition: 0.3s; }
        button:hover { background: #219150; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; background: #fff; }
        th, td { padding: 12px; border: 1px solid #eee; text-align: center; }
        th { background: #34495e; color: white; }
        tr:nth-child(even) { background: #f9f9f9; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🏦 نظام تحويل الأموال الآمن</h1>
        
        <?php echo $message; ?>
        

        <form method="POST">
            <h3>💰 إجراء تحويل جديد</h3>
            
            <label>من حساب:</label>
            <select name="from" required>
                <option value="">اختر المرسل</option>
                <?php while($row = $accounts->fetch_assoc()): ?>
                    <option value="<?php echo $row['id']; ?>">
                        <?php echo $row['name'] . ' (الرصيد: ' . $row['balance'] . ' ريال)'; ?>
                    </option>
                <?php endwhile; ?>
            </select>
            
            <?php $accounts->data_seek(0); ?>
            
            <label>إلى حساب:</label>
            <select name="to" required>

                <option value="">اختر المستقبل</option>
                <?php while($row = $accounts->fetch_assoc()): ?>
                    <option value="<?php echo $row['id']; ?>"><?php echo $row['name']; ?></option>
                <?php endwhile; ?>
            </select>
            
            <label>المبلغ (ريال):</label>
            <input type="number" name="amount" min="0.01" step="0.01" required placeholder="0.00">
            
            <button type="submit">🔁 إتمام عملية التحويل</button>
        </form>
        
        <h3>📊 أرصدة العملاء</h3>
        <?php $accounts->data_seek(0); ?>

        <table>
            <thead>
                <tr><th>المعرف</th><th>الاسم</th><th>الرصيد الحالي</th></tr>
            </thead>
            <tbody>
                <?php while($row = $accounts->fetch_assoc()): ?>
                <tr>
                    <td>#<?php echo $row['id']; ?></td>
                    <td><strong><?php echo $row['name']; ?></strong></td>
                    <td style="color: #27ae60; font-weight: bold;"><?php echo number_format($row['balance'], 2); ?> ريال</td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>

        
        <h3>📋 سجل آخر العمليات</h3>
        <table>
            <thead>
                <tr><th>من</th><th>إلى</th><th>المبلغ</th><th>التاريخ</th></tr>
            </thead>
            <tbody>
                <?php if($transactions->num_rows > 0): ?>
                    <?php while($row = $transactions->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo $row['sender']; ?></td>
                            <td><?php echo $row['receiver']; ?></td>
                            <td><?php echo $row['amount']; ?> ريال</td>
                            <td><small><?php echo $row['date']; ?></small></td>

                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="4">لا توجد سجلات حالياً</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</body>
</html>
