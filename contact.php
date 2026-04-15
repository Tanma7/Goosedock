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

$extraCss = <<<CSS
/* ── Contact page ── */
.contact-hero {
  background: linear-gradient(135deg, var(--navy-dk) 0%, var(--navy) 55%, var(--navy-lt) 100%);
  padding: var(--sp-10) 0 var(--sp-9);
  color: var(--white);
  text-align: center;
  position: relative;
  overflow: hidden;
}
.contact-hero::before {
  content: '';
  position: absolute;
  inset: 0;
  background: radial-gradient(ellipse 60% 50% at 50% 80%, rgba(46,117,182,.15) 0%, transparent 70%);
  pointer-events: none;
}
.contact-hero .breadcrumb {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  font-size: var(--text-sm);
  color: rgba(255,255,255,.55);
  margin-bottom: var(--sp-4);
  text-transform: uppercase;
  letter-spacing: .08em;
}
.contact-hero .breadcrumb a { color: var(--gold); }
.contact-hero h1 {
  font-size: var(--text-4xl);
  color: var(--white);
  margin-bottom: var(--sp-4);
  line-height: 1.2;
}
.contact-hero h1 .highlight { color: var(--gold); }
.contact-hero > .container > p {
  font-size: var(--text-lg);
  color: rgba(255,255,255,.75);
  max-width: 520px;
  margin: 0 auto;
  line-height: 1.7;
}

/* ── Layout ── */
.contact-grid {
  display: grid;
  grid-template-columns: 1fr 420px;
  gap: var(--sp-8);
  align-items: flex-start;
}

/* ── Form card ── */
.contact-form-card {
  background: var(--card-bg);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-md);
  padding: var(--sp-8);
}
.contact-form-card h2 {
  font-size: var(--text-2xl);
  margin-bottom: var(--sp-2);
}
.contact-form-card > p {
  font-size: var(--text-sm);
  color: var(--muted);
  margin-bottom: var(--sp-6);
}

.form-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: var(--sp-4);
}
.form-group { margin-bottom: var(--sp-5); }
.form-group label {
  display: block;
  font-size: var(--text-sm);
  font-weight: var(--fw-semibold);
  color: var(--navy);
  margin-bottom: var(--sp-2);
}
.form-group label .req { color: var(--danger); margin-left: 2px; }
.form-control {
  width: 100%;
  padding: 10px 14px;
  border: 1.5px solid var(--border);
  border-radius: var(--radius);
  font-size: var(--text-base);
  color: var(--text);
  background: var(--white);
  transition: border-color var(--duration) var(--ease), box-shadow var(--duration) var(--ease);
}
.form-control:focus {
  outline: none;
  border-color: var(--navy);
  box-shadow: 0 0 0 3px rgba(13,45,82,.10);
}
.form-control.invalid {
  border-color: var(--danger);
  box-shadow: 0 0 0 3px rgba(192,57,43,.08);
}
.form-control.valid { border-color: var(--success); }
textarea.form-control { resize: vertical; min-height: 140px; line-height: 1.6; }
select.form-control { cursor: pointer; }

.field-error {
  font-size: var(--text-xs);
  color: var(--danger);
  margin-top: var(--sp-1);
  display: none;
}
.field-error.show { display: block; }

.alert {
  padding: var(--sp-4) var(--sp-5);
  border-radius: var(--radius);
  font-size: var(--text-base);
  margin-bottom: var(--sp-5);
  border-left: 4px solid;
  display: flex;
  align-items: flex-start;
  gap: var(--sp-3);
}
.alert-success { background: var(--success-bg); border-color: var(--success); color: #065f3a; }
.alert-danger  { background: var(--danger-bg);  border-color: var(--danger);  color: #7f1d1d; }

/* ── Info sidebar ── */
.contact-info-card {
  background: var(--navy);
  border-radius: var(--radius-lg);
  padding: var(--sp-7);
  color: var(--white);
}
.contact-info-card h3 {
  color: var(--white);
  font-size: var(--text-xl);
  margin-bottom: var(--sp-6);
}
.info-item {
  display: flex;
  align-items: flex-start;
  gap: var(--sp-4);
  margin-bottom: var(--sp-5);
}
.info-item:last-of-type { margin-bottom: 0; }
.info-icon {
  flex-shrink: 0;
  width: 42px; height: 42px;
  background: rgba(255,255,255,.10);
  border-radius: var(--radius);
  display: flex; align-items: center; justify-content: center;
  font-size: 1rem;
  color: var(--gold);
}
.info-text strong {
  display: block;
  font-size: var(--text-sm);
  color: rgba(255,255,255,.50);
  text-transform: uppercase;
  letter-spacing: .06em;
  margin-bottom: 2px;
}
.info-text span {
  font-size: var(--text-base);
  color: var(--white);
  line-height: 1.4;
}

.info-divider {
  border: none;
  border-top: 1px solid rgba(255,255,255,.10);
  margin: var(--sp-6) 0;
}

.social-row {
  display: flex;
  gap: var(--sp-3);
  margin-top: var(--sp-2);
}
.social-btn {
  width: 40px; height: 40px;
  border-radius: var(--radius);
  background: rgba(255,255,255,.08);
  border: 1px solid rgba(255,255,255,.12);
  display: flex; align-items: center; justify-content: center;
  color: rgba(255,255,255,.70);
  font-size: .95rem;
  transition: all var(--duration) var(--ease);
  text-decoration: none;
}
.social-btn:hover {
  background: var(--gold);
  color: var(--navy);
  border-color: var(--gold);
}

.response-badge {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  background: rgba(27,122,62,.20);
  border: 1px solid rgba(27,122,62,.30);
  border-radius: var(--radius-full);
  padding: 5px var(--sp-4);
  font-size: var(--text-xs);
  color: #86efac;
  margin-top: var(--sp-5);
  font-weight: var(--fw-semibold);
}
.response-badge::before {
  content: '';
  width: 7px; height: 7px;
  background: #4ade80;
  border-radius: var(--radius-full);
  animation: pulse 1.8s infinite;
}
@keyframes pulse {
  0%,100% { opacity: 1; transform: scale(1); }
  50%      { opacity: .5; transform: scale(1.4); }
}

/* ── Use-case channels ── */
.channels-section { background: var(--bg-lt); }
.channels-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: var(--sp-5);
}
.channel-card {
  background: var(--card-bg);
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  padding: var(--sp-6);
  text-align: center;
  transition: box-shadow var(--duration) var(--ease), transform var(--duration) var(--ease);
}
.channel-card:hover {
  box-shadow: var(--shadow);
  transform: translateY(-3px);
}
.channel-icon {
  width: 56px; height: 56px;
  border-radius: var(--radius-full);
  display: flex; align-items: center; justify-content: center;
  font-size: 1.3rem;
  margin: 0 auto var(--sp-4);
}
.channel-card:nth-child(1) .channel-icon { background: rgba(13,45,82,.08);  color: var(--navy); }
.channel-card:nth-child(2) .channel-icon { background: rgba(232,160,32,.12); color: var(--gold-dk); }
.channel-card:nth-child(3) .channel-icon { background: rgba(27,122,62,.10);  color: var(--success); }
.channel-card h4 { font-size: var(--text-md); margin-bottom: var(--sp-2); }
.channel-card p  { font-size: var(--text-sm); color: var(--muted); line-height: 1.65; margin-bottom: var(--sp-4); }
.channel-card .channel-link {
  display: inline-flex;
  align-items: center;
  gap: var(--sp-2);
  font-size: var(--text-sm);
  font-weight: var(--fw-semibold);
  color: var(--navy);
}
.channel-card .channel-link:hover { color: var(--gold); }

/* ── Responsive ── */
@media (max-width: 1024px) {
  .contact-grid { grid-template-columns: 1fr; }
  .contact-info-card { order: -1; }
  .info-items-row {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: var(--sp-4);
  }
  .info-item { margin-bottom: 0; }
}
@media (max-width: 768px) {
  .contact-hero h1 { font-size: var(--text-3xl); }
  .form-row        { grid-template-columns: 1fr; }
  .channels-grid   { grid-template-columns: 1fr; }
  .info-items-row  { grid-template-columns: 1fr; }
}
@media (max-width: 480px) {
  .contact-form-card { padding: var(--sp-5); }
}
CSS;

require_once __DIR__ . '/includes/header.php';
?>

<!-- ════════════════════════════════════════════════════════
     HERO
═══════════════════════════════════════════════════════════ -->
<section class="contact-hero">
  <div class="container">

    <div class="breadcrumb">
      <a href="<?= APP_URL ?>/home.php">Home</a>
      <i class="fa-solid fa-chevron-right" style="font-size:.65em;opacity:.5"></i>
      Contact
    </div>

    <h1>We're Here to <span class="highlight">Help</span></h1>

    <p>
      Questions about a tender, bid, or your account? Want to explore Enterprise pricing? Drop us a message — we reply within one business day.
    </p>

  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     CONTACT CHANNELS
═══════════════════════════════════════════════════════════ -->
<section class="section-xs channels-section">
  <div class="container">
    <div class="channels-grid">

      <div class="channel-card">
        <div class="channel-icon"><i class="fa-solid fa-headset"></i></div>
        <h4>General Support</h4>
        <p>Account issues, platform questions, bid disputes, or anything else — our support team handles it all.</p>
        <a href="mailto:support@goosdock.in" class="channel-link">
          <i class="fa-solid fa-envelope"></i> support@goosdock.in
        </a>
      </div>

      <div class="channel-card">
        <div class="channel-icon"><i class="fa-solid fa-building"></i></div>
        <h4>Enterprise &amp; Partnerships</h4>
        <p>Looking for custom commission rates, multi-user accounts, API access, or white-label options?</p>
        <a href="mailto:enterprise@goosdock.in" class="channel-link">
          <i class="fa-solid fa-envelope"></i> enterprise@goosdock.in
        </a>
      </div>

      <div class="channel-card">
        <div class="channel-icon"><i class="fa-solid fa-shield-halved"></i></div>
        <h4>Security &amp; Trust</h4>
        <p>Reporting a vulnerability, a fraudulent account, or a compliance concern? We take security seriously.</p>
        <a href="mailto:trust@goosdock.in" class="channel-link">
          <i class="fa-solid fa-envelope"></i> trust@goosdock.in
        </a>
      </div>

    </div>
  </div>
</section>

<!-- ════════════════════════════════════════════════════════
     FORM + INFO
═══════════════════════════════════════════════════════════ -->
<section class="section">
  <div class="container">
    <div class="contact-grid">

      <!-- ── Contact form ── -->
      <div class="contact-form-card">
        <h2>Send Us a Message</h2>
        <p>Fill in the form and we'll get back to you within one business day.</p>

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

          <button type="submit" class="btn btn-gold btn-block" id="submitBtn">
            <i class="fa-solid fa-paper-plane"></i> Send Message
          </button>

          <p style="font-size:var(--text-xs);color:var(--muted);text-align:center;margin-top:var(--sp-3)">
            <i class="fa-solid fa-lock" style="color:var(--muted)"></i>
            Your message is encrypted in transit and never shared with third parties.
          </p>
        </form>
      </div>

      <!-- ── Info sidebar ── -->
      <div class="contact-info-card">
        <h3>Contact Information</h3>

        <div class="info-items-row">
          <div class="info-item">
            <div class="info-icon"><i class="fa-solid fa-envelope"></i></div>
            <div class="info-text">
              <strong>Email</strong>
              <span>support@goosdock.in</span>
            </div>
          </div>

          <div class="info-item">
            <div class="info-icon"><i class="fa-solid fa-phone"></i></div>
            <div class="info-text">
              <strong>Phone</strong>
              <span>+91 98765 00000</span>
            </div>
          </div>

          <div class="info-item">
            <div class="info-icon"><i class="fa-solid fa-clock"></i></div>
            <div class="info-text">
              <strong>Support Hours</strong>
              <span>Mon – Sat, 9 AM – 7 PM IST</span>
            </div>
          </div>

          <div class="info-item">
            <div class="info-icon"><i class="fa-solid fa-location-dot"></i></div>
            <div class="info-text">
              <strong>Registered Office</strong>
              <span>India</span>
            </div>
          </div>
        </div>

        <hr class="info-divider">

        <p style="font-size:var(--text-sm);color:rgba(255,255,255,.55);margin-bottom:var(--sp-3)">
          Follow us for platform updates and industry news
        </p>
        <div class="social-row">
          <a href="#" class="social-btn" aria-label="LinkedIn"><i class="fa-brands fa-linkedin-in"></i></a>
          <a href="#" class="social-btn" aria-label="Twitter / X"><i class="fa-brands fa-x-twitter"></i></a>
          <a href="#" class="social-btn" aria-label="WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
          <a href="#" class="social-btn" aria-label="Instagram"><i class="fa-brands fa-instagram"></i></a>
        </div>

        <div class="response-badge">
          Avg. response time: under 4 hours
        </div>

        <hr class="info-divider">

        <p style="font-size:var(--text-sm);color:rgba(255,255,255,.60);line-height:1.65">
          <strong style="color:rgba(255,255,255,.85)">Built by SOLVETAA</strong><br>
          Solutions &bull; Technology &bull; Aesthetics<br>
          <span style="font-size:var(--text-xs);color:rgba(255,255,255,.40)">For partnership or licensing enquiries, email enterprise@goosdock.in</span>
        </p>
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

require_once __DIR__ . '/includes/footer.php';
?>
