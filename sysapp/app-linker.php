<?php

$SECRET_KEY = "797d1cd56c22a62b9b0ac22ac194deab8e30a2de69329e16e979969568742dab";

function encryptData($data, $key) {
    $iv = openssl_random_pseudo_bytes(16);

    $encrypted = openssl_encrypt(
        json_encode($data),
        'AES-256-CBC',
        $key,
        0,
        $iv
    );

    $payload = base64_encode($iv . $encrypted);

    $signature = hash_hmac('sha256', $payload, $key);

    return $payload . "." . $signature;
}

$link = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $project = trim($_POST['project']);
    $amount = intval($_POST['amount']);
    $telegram = trim($_POST['telegram']);

    if ($project && $amount && $telegram) {

        $data = [
            "project" => $project,
            "amount" => $amount,
            "telegram" => $telegram
        ]; 

        $token = encryptData($data, $SECRET_KEY);

        $link = "https://paynow.payfa.app/pay?data=" . urlencode($token);
    }
}
?>

<!DOCTYPE html>
<html>
<head>
<title>Generate Payment Link</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<style>
body {
  margin:0;
  font-family: -apple-system, BlinkMacSystemFont, sans-serif;
  background: linear-gradient(135deg, #0f172a, #1e293b);
  color: #fff;
}

/* container */
.wrapper {
  max-width: 420px;
  margin: 40px auto;
  padding: 20px;
}

/* card */
.card {
  background: #111827;
  border-radius: 16px;
  padding: 20px;
  box-shadow: 0 10px 30px rgba(0,0,0,0.4);
}

/* title */
h2 {
  margin-bottom: 20px;
  font-size: 20px;
}

/* inputs */
input {
  width: 100%;
  padding: 14px;
  margin-bottom: 12px;
  border-radius: 10px;
  border: 1px solid #374151;
  background: #020617;
  color: #fff;
  font-size: 14px;
}

/* button */
button {
  width: 100%;
  padding: 14px;
  border-radius: 10px;
  border: none;
  background: linear-gradient(135deg, #8b5cf6, #6366f1);
  color: #fff;
  font-weight: 600;
  cursor: pointer;
}

/* output */
.output {
  margin-top: 20px;
  background: #020617;
  padding: 14px;
  border-radius: 10px;
  font-size: 13px;
  word-break: break-all;
}

/* copy button */
.copy-btn {
  margin-top: 10px;
  padding: 10px;
  background: transparent;
  border: 1px solid #8b5cf6;
  color: #8b5cf6;
  border-radius: 8px;
  cursor: pointer;
}

/* success text */
.success {
  font-size: 13px;
  color: #22c55e;
  margin-top: 8px;
}
</style>
</head>

<body>

<div class="wrapper">
  <div class="card">

    <h2>Generate Payment Link</h2>

    <form method="POST">
      <input name="project" placeholder="Project Name" required>
      <input name="amount" type="number" placeholder="Amount" required>
      <input name="telegram" placeholder="Contact Link" required>

      <button type="submit">Generate Link</button>
    </form>

    <?php if ($link): ?>
    <div class="output" id="linkBox">
      <?php echo htmlspecialchars($link); ?>
    </div>

    <button class="copy-btn" onclick="copyLink()">Copy Link</button>

    <div class="success" id="copyStatus"></div>
    <?php endif; ?>

  </div>
</div>


<footer style="
  margin-top:40px;
  text-align:center;
  font-size:12px;
  color:#64748b;
  padding:20px 10px;
  border-top:1px solid rgba(255,255,255,0.05);
">
  Built by 
  <strong style="color:#cbd5f5;">Bytebloom Tech LTD</strong> 路 
  <a href="https://instagram.com/bytebloomtechltd" target="_blank" 
     style="color:#e1306c;text-decoration:none;font-weight:500;">
     @bytebloomtechltd
  </a>
</footer>

<script>
function copyLink() {
  const text = document.getElementById('linkBox').innerText;

  navigator.clipboard.writeText(text).then(() => {
    const status = document.getElementById('copyStatus');
    status.innerText = "Link copied!";
    setTimeout(() => status.innerText = "", 2000);
  });
}
</script>

</body>
</html>