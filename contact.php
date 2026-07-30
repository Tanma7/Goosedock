<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';

if (isLoggedIn()) { redirectByRole(); }

$pageTitle = 'Contact Us — GooseDock';
$pageDesc  = 'Get in touch with the GooseDock team. We\'re here to help clients, agencies, and enterprise partners get the most out of the platform.';
$activeNav = 'contact';

/* ── Handle form POST ─────────────────────────────────── */
$formSuccess = false;
$formError   = '';
$formData    = ['name' => '', 'email' => '', 'subject' => '', 'role' => '', 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF
    if (empty($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        $formError = 'Security check failed. Please refresh and try again.';
    } else {
        $name    = trim($_POST['name']    ?? '');
        $email   = trim($_POST['email']   ?? '');
        $subject = trim($_POST['subject'] ?? '');
        $role    = trim($_POST['role']    ?? '');
        $message = trim($_POST['message'] ?? '');

        // Validation
        if (strlen($name) < 2) {
            $formError = 'Please enter your full name.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $formError = 'Please enter a valid email address.';
        } elseif (strlen($subject) < 4) {
            $formError = 'Please enter a subject.';
        } elseif (strlen($message) < 20) {
            $formError = 'Message must be at least 20 characters.';
        } else {
            // Store in DB or send email — basic email for now
            $to      = defined('ADMIN_EMAIL') ? ADMIN_EMAIL : 'admin@example.com';
            $nameE   = htmlspecialchars($name,    ENT_QUOTES, 'UTF-8');
            $subjectE= htmlspecialchars($subject, ENT_QUOTES, 'UTF-8');
            $roleE   = htmlspecialchars($role,    ENT_QUOTES, 'UTF-8');
            $msgE    = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

            $headers  = "From: noreply@goosdock.in\r\n";
            $headers .= "Reply-To: {$email}\r\n";
            $headers .= "Content-Type: text/html; charset=UTF-8\r\n";

            $body = "
<h3>New Contact Form Submission</h3>
<p><strong>Name:</strong> {$nameE}</p>
<p><strong>Email:</strong> {$email}</p>
<p><strong>Role:</strong> {$roleE}</p>
<p><strong>Subject:</strong> {$subjectE}</p>
<hr>
<p>{$msgE}</p>
";
            @mail($to, "[GooseDock Contact] {$subject}", $body, $headers);
            $formSuccess = true;
            $formData = ['name' => '', 'email' => '', 'subject' => '', 'role' => '', 'message' => ''];
        }

        if (!$formSuccess) {
            $formData = [
                'name'    => htmlspecialchars($name,    ENT_QUOTES, 'UTF-8'),
                'email'   => htmlspecialchars($email,   ENT_QUOTES, 'UTF-8'),
                'subject' => htmlspecialchars($subject, ENT_QUOTES, 'UTF-8'),
                'role'    => htmlspecialchars($role,    ENT_QUOTES, 'UTF-8'),
                'message' => htmlspecialchars($message, ENT_QUOTES, 'UTF-8'),
            ];
        }
    }
}

// Regenerate CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$extraCss = require __DIR__ . '/includes/contact-css.php';

require_once __DIR__ . '/includes/header.php';
?>
<script>document.body.classList.add("has-public-rails");</script>
<div class="gd-public-shell">
<?php
include __DIR__ . "/includes/public-left-rail.php";
include __DIR__ . "/includes/public-right-rail.php";
?>

<!-- ════════════════════════════════════════════════════════
     HERO
═══════════════════════════════════════════════════════════ -->
<section class="contact-hero">
  <div class="container">
    <span class="s-label"><i class="fa-solid fa-headset"></i> Get in Touch</span>
    <h1>We're Here to <span>Help</span></h1>
    <p>
      Questions about a tender, bid, or your account? Want to explore Enterprise pricing? Drop us a message — we reply within one business day.
    </p>
  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     FORM + INFO
═══════════════════════════════════════════════════════════ -->
<section class="section">
  <div class="container">
    <div class="contact-grid">
      <!-- ── Info strip (top, charcoal, 4-col) ── -->
      <div class="contact-info-card">
        <div class="info-items-row">
          <div class="info-item">
            <div class="info-icon"><i class="fa-solid fa-envelope"></i></div>
            <div class="info-text">
              <strong>Email</strong>
              <span>info@goosedock.com</span>
            </div>
          </div>
          <div class="info-item">
            <div class="info-icon"><i class="fa-solid fa-phone"></i></div>
            <div class="info-text">
              <strong>Phone</strong>
              <span><a href="tel:+919202122430" style="color:inherit;text-decoration:none">+919993099947 </a></span>
            </div>
          </div>
          <div class="info-item">
            <div class="info-icon"><i class="fa-solid fa-clock"></i></div>
            <div class="info-text">
              <strong>Hours</strong>
              <span>Mon–Sat · 9AM–7PM</span>
            </div>
          </div>
          <div class="info-item">
            <div class="info-icon"><i class="fa-brands fa-whatsapp"></i></div>
            <div class="info-text">
              <strong>WhatsApp</strong>
              <span><a href="https://wa.me/919993099947" target="_blank" rel="noopener" style="color:inherit;text-decoration:none">+91 9993099947</a></span>
            </div>
          </div>
        </div>
      </div>

      <!-- ── Contact form ── -->
      <div class="contact-form-card">
        <span class="form-eyebrow">Write to Us</span>
        <h2>Send us a <em>message</em></h2>
        <p>Fill in the form and we'll get back to you within one business day. Your message is treated confidentially.</p>

        <?php if ($formSuccess): ?>
        <div class="alert alert-success">
          <i class="fa-solid fa-circle-check fa-lg"></i>
          <div>
            <strong>Message sent!</strong><br>
            Thanks for reaching out. Our team will reply to <strong><?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?></strong> within one business day.
          </div>
        </div>
        <?php elseif ($formError): ?>
        <div class="alert alert-danger">
          <i class="fa-solid fa-circle-exclamation fa-lg"></i>
          <div><?= htmlspecialchars($formError, ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <?php endif; ?>

        <form id="contactForm" method="POST" action="" novalidate>
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

          <div class="form-row">
            <div class="form-group">
              <label for="name">Full Name <span class="req">*</span></label>
              <input type="text" id="name" name="name" class="form-control"
                     placeholder="Rajesh Kumar"
                     value="<?= $formData['name'] ?>" autocomplete="name" required>
              <div class="field-error" id="nameErr">Please enter your full name.</div>
            </div>
            <div class="form-group">
              <label for="email">Email Address <span class="req">*</span></label>
              <input type="email" id="email" name="email" class="form-control"
                     placeholder="you@company.com"
                     value="<?= $formData['email'] ?>" autocomplete="email" required>
              <div class="field-error" id="emailErr">Please enter a valid email.</div>
            </div>
          </div>

          <div class="form-row">
            <div class="form-group">
              <label for="role">I am a <span class="req">*</span></label>
              <select id="role" name="role" class="form-control" required>
                <option value="" disabled <?= $formData['role'] === '' ? 'selected' : '' ?>>— Select your role —</option>
                <option value="client"     <?= $formData['role'] === 'client'     ? 'selected' : '' ?>>Security Client (Hiring)</option>
                <option value="agency"     <?= $formData['role'] === 'agency'     ? 'selected' : '' ?>>Security Agency (Bidding)</option>
                <option value="enterprise" <?= $formData['role'] === 'enterprise' ? 'selected' : '' ?>>Enterprise / Large Org</option>
                <option value="other"      <?= $formData['role'] === 'other'      ? 'selected' : '' ?>>Other / General Inquiry</option>
              </select>
              <div class="field-error" id="roleErr">Please select your role.</div>
            </div>
            <div class="form-group">
              <label for="subject">Subject <span class="req">*</span></label>
              <input type="text" id="subject" name="subject" class="form-control"
                     placeholder="e.g. Question about bid submission"
                     value="<?= $formData['subject'] ?>" required>
              <div class="field-error" id="subjectErr">Please enter a subject.</div>
            </div>
          </div>

          <div class="form-group">
            <label for="message">Message <span class="req">*</span></label>
            <textarea id="message" name="message" class="form-control"
                      placeholder="Describe your question or issue in detail..."
                      required><?= $formData['message'] ?></textarea>
            <div class="field-error" id="messageErr">Message must be at least 20 characters.</div>
          </div>

          <div class="form-footer">
            <span class="secure-note">
              <i class="fa-solid fa-lock-keyhole"></i>
              Encrypted in transit · Never shared
            </span>
            <button type="submit" class="btn btn-primary" id="submitBtn">
              <i class="fa-solid fa-paper-plane"></i> Send Message <i class="fa-solid fa-arrow-right"></i>
            </button>
          </div>
        </form>
      </div>

    </div>
  </div>
</section>

<?php
$extraJs = <<<JS
// Client-side form validation
(function(){
  const form    = document.getElementById('contactForm');
  if (!form) return;

  function validate(field, errId, check) {
    const el  = document.getElementById(field);
    const err = document.getElementById(errId);
    if (!el || !err) return true;
    const ok = check(el.value.trim());
    el.classList.toggle('invalid', !ok);
    el.classList.toggle('valid',    ok);
    err.classList.toggle('show',   !ok);
    return ok;
  }

  function isEmail(v) { return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v); }

  form.addEventListener('submit', function(e){
    const v1 = validate('name',    'nameErr',    function(v){ return v.length >= 2; });
    const v2 = validate('email',   'emailErr',   isEmail);
    const v3 = validate('role',    'roleErr',    function(v){ return v !== ''; });
    const v4 = validate('subject', 'subjectErr', function(v){ return v.length >= 4; });
    const v5 = validate('message', 'messageErr', function(v){ return v.length >= 20; });

    if (!(v1 && v2 && v3 && v4 && v5)) {
      e.preventDefault();
      form.querySelector('.invalid').focus();
    } else {
      const btn = document.getElementById('submitBtn');
      if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Sending…';
      }
    }
  });

  // Live validation on blur
  ['name','email','role','subject','message'].forEach(function(id){
    const el = document.getElementById(id);
    if (!el) return;
    el.addEventListener('blur', function(){
      const checks = {
        name:    function(v){ return v.length >= 2; },
        email:   isEmail,
        role:    function(v){ return v !== ''; },
        subject: function(v){ return v.length >= 4; },
        message: function(v){ return v.length >= 20; }
      };
      const errs = {name:'nameErr',email:'emailErr',role:'roleErr',subject:'subjectErr',message:'messageErr'};
      validate(id, errs[id], checks[id]);
    });
  });
})();
JS;
?>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
