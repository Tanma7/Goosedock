<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/vendor_profile.php';

if (isLoggedIn()) { redirectByRole(); }

$flash   = getFlash();
$initTab = in_array($_GET['tab'] ?? '', ['client','agency','vendor']) ? $_GET['tab'] : '';

$vendorCategoriesJson = json_encode(array_values(array_filter(VENDOR_CATEGORIES, fn($c) => $c !== 'Other')), JSON_UNESCAPED_UNICODE);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Create Account — GooseDock</title>
  <meta name="description" content="Create your GooseDock account. Register as a client or a PSARA-verified security agency.">
  <link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png"><link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&family=Caveat:wght@400;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/responsive.css">
  <script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
  <style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
    html,body{min-height:100%;background:#FAF9F5;color:#1a1414;font-family:'Inter',system-ui,sans-serif;-webkit-font-smoothing:antialiased}
    h1,h2,h3,h4,h5,h6{font-family:'Plus Jakarta Sans',sans-serif}
    a{text-decoration:none;color:inherit}

    :root{
      --bg-base:#FAF9F5;--bg-deep:#e4d8bf;--bg-dark:#1a1414;
      --cta:#2c6a54;--cta-hover:#2c6a54;
      --copper:#c0654a;--copper-dk:#c0654a;
      --gold:#a68a4a;--olive:#4d6530;
      --text:#1a1414;--text2:rgba(26,20,20,.72);--text3:rgba(26,20,20,.52);
      --err:#c0654a;--ok:#4d6530;
      --font-head:'Plus Jakarta Sans',sans-serif;
      --font-body:'Inter',sans-serif;
    }

    body::before{content:'';position:fixed;inset:0;background-image:radial-gradient(circle,rgba(26,20,20,.05) 1px,transparent 1px);background-size:40px 40px;z-index:-1;pointer-events:none;opacity:.6}

    /* TOPBAR */
    .topbar{height:54px;background:#2c6a54;border-bottom:2px solid #c0654a;display:flex;align-items:center;padding:0 32px;position:sticky;top:0;z-index:50;box-shadow:0 4px 20px rgba(0,0,0,.08);overflow:hidden}
    .topbar::before{content:'';position:absolute;inset:0;background-image:none;pointer-events:none}
    .topbar-brand{display:flex;align-items:center;gap:12px;font-family:var(--font-head);font-size:1.2rem;font-weight:800;color:#FAF9F5;letter-spacing:-.3px;position:relative;z-index:1}
    .topbar-brand em{font-style:normal;color:#c0654a}
    .topbar-right{margin-left:auto;font-size:0.8rem;color:rgba(239,229,208,.55);font-weight:500;position:relative;z-index:1}
    .topbar-right a{color:#c0654a;font-weight:700;transition:color .2s;margin-left:4px;border-bottom:1px dashed rgba(192,101,74,.4);padding-bottom:1px}
    .topbar-right a:hover{color:#FAF9F5;border-bottom-color:#FAF9F5}

    /* PAGE */
    .page-body{padding:44px 24px 60px;display:flex;justify-content:center;align-items:flex-start;position:relative;min-height:calc(100vh - 180px)}

    .wizard-card{
      width:100%;max-width:620px;
      background:rgba(255,250,240,.65);backdrop-filter:blur(24px) saturate(160%);-webkit-backdrop-filter:blur(24px) saturate(160%);
      border:1px solid rgba(0,0,0,.12);border-top:3px solid #c0654a;
      padding:40px 44px;position:relative;
      box-shadow:0 30px 70px rgba(0,0,0,.15),0 10px 24px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.8);
      animation:riseIn .6s cubic-bezier(.22,1,.36,1) both;
      transition:max-width .4s cubic-bezier(.4,0,.2,1);
    }
    /* Role-select step needs more horizontal room for 3 cards side-by-side */
    .wizard-card.is-role-step{max-width:880px}
    .wizard-card::before{content:'';position:absolute;top:0;right:0;width:60px;height:60px;background:#c0654a;clip-path:polygon(100% 0,100% 100%,0 0);pointer-events:none;opacity:.18}
    @keyframes riseIn{from{opacity:0;transform:translateY(20px)}to{opacity:1;transform:translateY(0)}}
    @media(max-width:600px){.wizard-card{padding:28px 22px}}

    /* Progress bar */
    .progress-wrap{display:flex;align-items:center;gap:8px;margin-bottom:32px}
    .progress-step{flex:1;height:4px;background:rgba(0,0,0,.1);transition:all .4s cubic-bezier(.22,1,.36,1);position:relative;overflow:hidden}
    .progress-step.done{background:#c0654a;box-shadow:0 2px 6px rgba(192,101,74,.25)}
    .progress-step.active{background:#2c6a54;box-shadow:0 2px 8px rgba(44,106,84,.3)}
    .progress-step.active::after{content:'';position:absolute;inset:0;background:rgba(255,255,255,.35);animation:progressShine 1.6s ease-in-out infinite}
    @keyframes progressShine{0%{transform:translateX(-100%)}100%{transform:translateX(100%)}}
    .progress-label{font-family:var(--font-body);font-size:0.65rem;font-weight:800;color:#c0654a;letter-spacing:1.6px;text-transform:uppercase;white-space:nowrap}

    /* Step heading */
    .step-head{margin-bottom:26px;animation:fadeInDown .5s cubic-bezier(.22,1,.36,1) both}
    .step-eyebrow{display:inline-flex;align-items:center;gap:8px;font-size:0.62rem;font-weight:800;letter-spacing:2.5px;text-transform:uppercase;color:#c0654a;margin-bottom:10px;padding:3px 0}
    .step-eyebrow::before{content:'';width:20px;height:2px;background:#c0654a;display:inline-block;box-shadow:0 2px 4px rgba(192,101,74,.3)}
    .step-title{font-family:var(--font-head);font-size:1.75rem;font-weight:800;color:var(--text);line-height:1.15;letter-spacing:-.8px}
    .step-title em{font-style:normal;color:#c0654a;font-weight:900}
    .step-sub{font-size:0.92rem;color:var(--text2);margin-top:8px;line-height:1.6;max-width:480px}

    /* Flash */
    .flash{display:flex;align-items:flex-start;gap:10px;padding:12px 14px;font-size:0.88rem;font-weight:500;margin-bottom:22px;border:1px solid;border-left-width:3px;animation:fadeInDown .5s ease backwards}
    .flash.ok{background:rgba(77,101,48,.1);color:#4d6530;border-color:rgba(77,101,48,.3);border-left-color:#4d6530}
    .flash.err{background:rgba(192,101,74,.1);color:#c0654a;border-color:rgba(192,101,74,.3);border-left-color:#c0654a}

    /* ── Role cards (editorial, sharp-corner) ────────────────────── */
    .role-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:12px}
    @media(max-width:900px){.role-grid{grid-template-columns:1fr 1fr}}
    @media(max-width:560px){.role-grid{grid-template-columns:1fr}}

    .role-card{
      position:relative;
      padding:24px 22px 22px;
      background:#fffdf7;
      border:1px solid rgba(26,20,20,.10);
      cursor:pointer;
      display:flex;flex-direction:column;
      transition:transform .3s cubic-bezier(.4,0,.2,1), border-color .25s, box-shadow .3s;
      overflow:hidden;
      box-shadow:0 6px 16px rgba(0,0,0,.05);
    }
    /* Top accent bar */
    .role-card::before{
      content:'';position:absolute;left:0;right:0;top:0;height:3px;
      background:#c0654a;
      transform:scaleX(0);transform-origin:left;
      transition:transform .35s ease;
    }
    .role-card:hover{
      transform:translateY(-4px);
      border-color:rgba(192,101,74,.4);
      box-shadow:0 18px 30px rgba(192,101,74,.12), 0 4px 10px rgba(0,0,0,.06);
    }
    .role-card:hover::before{transform:scaleX(1)}
    .role-card.selected{
      border-color:#c0654a;background:#fff;
      box-shadow:0 20px 40px rgba(192,101,74,.18), 0 6px 12px rgba(0,0,0,.08);
    }
    .role-card.selected::before{transform:scaleX(1);height:4px}
    .role-card.selected::after{
      content:'';position:absolute;top:44px;right:14px;
      width:24px;height:24px;
      background:#c0654a url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23fff' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='20 6 9 17 4 12'/%3E%3C/svg%3E") center/14px no-repeat;
      box-shadow:0 4px 10px rgba(192,101,74,.45);
    }

    /* Editorial corner ribbon — replaces the rounded pill badge */
    .role-card-flag{
      position:absolute;top:0;right:0;
      padding:5px 12px 5px 14px;
      font-family:var(--font-head);
      font-size:.56rem;font-weight:900;letter-spacing:1.4px;text-transform:uppercase;
      color:#FAF9F5;
      background:#2c6a54;
      box-shadow:0 3px 7px rgba(0,0,0,.18);
      clip-path:polygon(0 0, 100% 0, 100% 100%, 8px 100%, 0 calc(100% - 8px));
      z-index:2;
    }
    .role-card-flag.coral{background:#c0654a;color:#FFD79E}
    .role-card-flag.sage{background:#2c6a54;color:#FFD79E}
    .role-card-flag.gold{background:#FFD79E;color:#1a1414}

    /* Header — icon stacked above title so title gets full card width */
    .role-card-head{
      display:flex;flex-direction:column;align-items:flex-start;gap:12px;
      margin-bottom:14px;
    }
    .role-card-head-text{display:flex;flex-direction:column;gap:2px}
    .role-card-icon{
      width:42px;height:42px;flex-shrink:0;
      border-radius:50%;
      display:flex;align-items:center;justify-content:center;
      color:#fffbf2;
      background:radial-gradient(circle at 30% 25%, #3d8a6f 0%, #2c6a54 50%, #1f5742 100%);
      border:1px solid rgba(44,106,84,.5);
      box-shadow:
        0 8px 16px rgba(44,106,84,.4),
        0 3px 6px rgba(0,0,0,.1),
        inset 0 2px 4px rgba(255,255,255,.35),
        inset 0 -2px 4px rgba(44,106,84,.4),
        inset 2px 2px 3px rgba(255,255,255,.18);
      transform:perspective(260px) rotateX(10deg) rotateY(-10deg);
      transition:transform .35s cubic-bezier(.4,0,.2,1);
    }
    .role-card:hover .role-card-icon,
    .role-card.selected .role-card-icon{
      transform:perspective(260px) rotateX(0) rotateY(0) scale(1.04);
    }
    .role-card.selected .role-card-icon{
      background:radial-gradient(circle at 30% 25%, #f5c8a8 0%, #c0654a 50%, #a14e36 100%);
      border-color:rgba(192,101,74,.45);
      box-shadow:
        0 10px 20px rgba(192,101,74,.5),
        0 3px 6px rgba(0,0,0,.1),
        inset 0 3px 5px rgba(255,255,255,.4),
        inset 0 -3px 5px rgba(192,101,74,.4),
        inset 2px 2px 4px rgba(255,255,255,.25);
    }
    .role-card-icon svg{
      width:18px;height:18px;
      filter:drop-shadow(0 2px 3px rgba(0,0,0,.25));
    }
    .role-card-title{
      font-family:var(--font-head);
      font-size:1.15rem;font-weight:900;color:var(--text);
      letter-spacing:-.4px;line-height:1.1;
    }
    .role-card-kicker{
      display:block;
      font-family:var(--font-head);
      font-size:.55rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;
      color:#c0654a;
      white-space:nowrap;
    }
    .role-card-desc{
      font-size:.78rem;color:var(--text2);line-height:1.5;
      margin-bottom:12px;
    }

    /* Feature list */
    .role-card-feats{
      list-style:none;padding:10px 0 0;margin:0;
      border-top:1px dashed rgba(44,106,84,.22);
      display:flex;flex-direction:column;gap:7px;
    }
    .role-card-feat{
      display:flex;align-items:center;gap:8px;
      font-family:var(--font-body);
      font-size:.72rem;font-weight:600;color:#1a1414;
      letter-spacing:.1px;
      line-height:1.3;
    }
    .role-card-feat::before{
      content:'';width:14px;height:14px;flex-shrink:0;
      background:#2c6a54 url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23fff' stroke-width='3.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='20 6 9 17 4 12'/%3E%3C/svg%3E") center/9px no-repeat;
    }
    /* Coral variant for vendor card features */
    .role-card[data-role="vendor"] .role-card-feat::before{background-color:#c0654a}
    .role-card[data-role="vendor"] .role-card-kicker{color:#c0654a}

    /* Slight stagger animation on grid mount */
    .role-card{animation:fadeInUp .55s cubic-bezier(.22,1,.36,1) both}
    .role-card:nth-child(2){animation-delay:.06s}
    .role-card:nth-child(3){animation-delay:.12s}

    /* Form fields */
    .f-row{display:grid;grid-template-columns:1fr 1fr;gap:14px}
    @media(max-width:520px){.f-row{grid-template-columns:1fr}}
    .f-group{display:flex;flex-direction:column;gap:7px;margin-bottom:16px}
    .f-group:last-child{margin-bottom:0}
    .f-label{font-family:var(--font-body);font-size:0.72rem;font-weight:700;color:var(--text);letter-spacing:.5px;text-transform:uppercase}
    .f-label .req{color:#c0654a;margin-left:2px}
    .f-hint{font-size:0.72rem;color:var(--text3);font-weight:500;margin-top:2px}
    .inp-shell{position:relative}
    .f-input,.f-select{width:100%;height:46px;padding:0 14px;background:rgba(255,250,240,.85);border:1px solid rgba(0,0,0,.15);font-family:var(--font-body);font-size:0.92rem;font-weight:500;color:var(--text);outline:none;transition:all .22s cubic-bezier(.4,0,.2,1);box-shadow:inset 0 2px 4px rgba(0,0,0,.04),inset 0 1px 0 rgba(255,255,255,.6)}
    .f-input.pw-r{padding-right:44px}
    .f-input::placeholder{color:rgba(26,20,20,.32);font-weight:400}
    .f-input:hover,.f-select:hover{border-color:rgba(0,0,0,.08);background:rgba(255,250,240,.95)}
    .f-input:focus,.f-select:focus{border-color:#c0654a;background:#fff;box-shadow:0 0 0 3px rgba(192,101,74,.15),inset 0 2px 4px rgba(0,0,0,.03)}
    .f-input.has-err{border-color:#c0654a;box-shadow:0 0 0 3px rgba(192,101,74,.12);animation:shake .35s}
    @keyframes shake{0%,100%{transform:translateX(0)}25%{transform:translateX(-4px)}75%{transform:translateX(4px)}}

    .f-file{width:100%;padding:14px 16px;background:rgba(255,250,240,.6);border:1.5px dashed rgba(192,101,74,.4);cursor:pointer;outline:none;font-family:var(--font-body);font-size:0.85rem;color:var(--text2);font-weight:500;transition:all .22s}
    .f-file:hover{border-color:#c0654a;background:rgba(192,101,74,.08);color:var(--text)}
    .f-file::file-selector-button{margin-right:12px;padding:6px 14px;background:#2c6a54;color:#fff;border:none;font-weight:700;font-size:0.75rem;letter-spacing:.5px;text-transform:uppercase;cursor:pointer;transition:background .2s;font-family:var(--font-body)}
    .f-file::file-selector-button:hover{background:#2c6a54}

    .pw-btn{position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;padding:6px;color:rgba(26,20,20,.4);display:flex;align-items:center;transition:color .2s}
    .pw-btn:hover{color:#c0654a}
    .pw-btn svg{width:17px;height:17px}
    .pw-strength{display:flex;gap:4px;margin-top:8px}
    .pw-bar{flex:1;height:4px;background:rgba(0,0,0,.08);transition:background .3s}

    .terms-row{display:flex;align-items:flex-start;gap:11px;margin:22px 0;font-size:0.86rem;color:var(--text2);font-weight:500;line-height:1.5;padding:14px 16px;background:rgba(192,101,74,.05);border-left:3px solid #c0654a}
    .terms-row input{width:18px;height:18px;accent-color:#2c6a54;cursor:pointer;margin-top:2px;flex-shrink:0}
    .terms-row a{color:#c0654a;font-weight:700;border-bottom:1px dashed rgba(192,101,74,.4);padding-bottom:1px}
    .terms-row a:hover{color:#2c6a54;border-bottom-color:#2c6a54}

    .wizard-nav{display:flex;gap:12px;margin-top:28px;align-items:center}
    .btn-back{display:inline-flex;align-items:center;gap:7px;padding:12px 18px;background:rgba(255,250,240,.6);color:var(--text2);font-family:var(--font-body);font-size:0.78rem;font-weight:700;text-transform:uppercase;letter-spacing:.5px;border:1px solid rgba(0,0,0,.15);cursor:pointer;transition:all .22s cubic-bezier(.4,0,.2,1);box-shadow:0 4px 10px rgba(0,0,0,.06),inset 0 1px 0 rgba(255,255,255,.7)}
    .btn-back:hover{background:rgba(192,101,74,.08);color:var(--text);border-color:#c0654a;transform:translateX(-2px)}
    .btn-back svg{width:14px;height:14px}

    .btn-next{flex:1;height:50px;color:#FAF9F5;background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);border:1px solid #2c6a54;border-radius:10px;cursor:pointer;font-family:var(--font-body);font-size:0.9rem;font-weight:700;letter-spacing:.5px;text-transform:uppercase;display:flex;align-items:center;justify-content:center;gap:9px;position:relative;overflow:hidden;transition:all .25s cubic-bezier(.4,0,.2,1);box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15);text-shadow:0 1px 2px rgba(0,0,0,.35)}
    .btn-next::before{content:'';position:absolute;top:0;left:-100%;width:80%;height:100%;background:rgba(255,255,255,.15);transform:skewX(-20deg);transition:left .5s;pointer-events:none}
    .btn-next:hover{color:#FAF9F5;transform:translateY(-1px);box-shadow:0 10px 20px rgba(44,106,84,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18)}
    .btn-next:hover::before{left:130%}
    .btn-next:disabled{opacity:.6;cursor:not-allowed;transform:none}
    .btn-next svg{width:16px;height:16px;filter:drop-shadow(0 1px 2px rgba(0,0,0,.1));transition:transform .25s}
    .btn-next:hover svg:last-child{transform:translateX(4px)}

    .signin-link{text-align:center;margin-top:18px;font-size:0.85rem;color:var(--text3);font-weight:500}
    .signin-link a{color:#c0654a;font-weight:800;transition:all .2s}
    .signin-link a:hover{color:#2c6a54;text-decoration:underline;text-underline-offset:2px}

    /* Success state */
    .success-state{display:none;text-align:center;padding:28px 16px 16px;animation:fadeInUp .6s cubic-bezier(.22,1,.36,1) both}
    .s-icon{display:inline-flex;align-items:center;justify-content:center;width:88px;height:88px;margin-bottom:24px;background:#4d6530;color:#fff;box-shadow:0 20px 40px rgba(77,101,48,.4),0 6px 14px rgba(77,101,48,.25),inset 0 2px 0 rgba(255,255,255,.3),inset 0 -2px 0 rgba(0,0,0,.07);transform:perspective(300px) rotateX(12deg) rotateY(-12deg);animation:stampIn .8s cubic-bezier(.34,1.4,.64,1) .2s both}
    @keyframes stampIn{0%{opacity:0;transform:perspective(300px) rotateX(12deg) rotateY(-12deg) scale(.5)}100%{opacity:1;transform:perspective(300px) rotateX(12deg) rotateY(-12deg) scale(1)}}
    .s-icon svg{width:44px;height:44px;filter:drop-shadow(0 2px 4px rgba(0,0,0,.1))}
    .s-title{font-family:var(--font-head);font-size:2rem;font-weight:800;color:var(--text);margin-bottom:12px;letter-spacing:-.8px}
    .s-title em{font-style:normal;color:#c0654a;font-weight:900}
    .s-desc{font-size:0.95rem;color:var(--text2);line-height:1.7;max-width:380px;margin:0 auto 28px}
    .s-desc strong{color:#c0654a;font-weight:800}
    .btn-go-login{display:inline-flex;align-items:center;gap:9px;padding:14px 32px;color:#FAF9F5;background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);font-family:var(--font-body);font-size:0.88rem;font-weight:800;text-transform:uppercase;letter-spacing:1px;border:1px solid #2c6a54;border-radius:10px;box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15);text-shadow:0 1px 2px rgba(0,0,0,.35);transition:all .25s cubic-bezier(.4,0,.2,1)}
    .btn-go-login:hover{color:#FAF9F5;transform:translateY(-1px);box-shadow:0 10px 20px rgba(44,106,84,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18)}
    .btn-go-login svg{width:17px;height:17px;filter:drop-shadow(0 1px 2px rgba(0,0,0,.1))}

    /* ══════ AGENCY ONE-QUESTION FLOW (Typeform-style) ══════ */
    .agency-chat{display:none}
    /* Brand header inside card */
    .chat-brand-head{display:flex;align-items:center;gap:14px;margin-bottom:22px;padding-bottom:18px;border-bottom:1px dashed rgba(0,0,0,.12);animation:fadeInDown .5s ease both}
    .chat-brand-logo{font-family:var(--font-head);font-size:1.3rem;font-weight:800;color:var(--text);letter-spacing:-.3px;flex-shrink:0;text-decoration:none;display:inline-flex;align-items:center;transition:opacity .2s;text-shadow:0 2px 8px rgba(192,101,74,.12)}
    .chat-brand-logo em{font-style:normal;color:#c0654a;font-weight:900}
    .chat-brand-logo:hover{opacity:.85}
    .chat-brand-meta{display:flex;flex-direction:column;flex:1;min-width:0;padding-left:14px;border-left:2px solid rgba(192,101,74,.25)}
    .chat-brand-tag{font-family:var(--font-head);font-size:0.82rem;font-weight:800;color:var(--text);letter-spacing:-.1px;line-height:1.1;text-transform:uppercase;letter-spacing:.5px}
    .chat-brand-sub{font-size:0.7rem;color:var(--text3);font-weight:500;margin-top:3px}
    /* Subtle progress dots */
    .chat-progress{display:flex;gap:5px;justify-content:center;padding:0 0 28px;flex-wrap:wrap}
    .chat-dot{width:8px;height:8px;background:rgba(0,0,0,.15);transition:all .35s cubic-bezier(.22,1,.36,1)}
    .chat-dot.done{background:#c0654a;box-shadow:0 0 6px rgba(192,101,74,.4)}
    .chat-dot.active{background:#2c6a54;width:24px;box-shadow:0 0 8px rgba(44,106,84,.5)}

    /* Step counter */
    .chat-step-count{text-align:center;font-size:0.7rem;color:var(--text3);font-weight:800;letter-spacing:2px;text-transform:uppercase;margin-bottom:10px}

    /* Question stage — one at a time, replaces previous */
    .chat-stage{min-height:300px;display:flex;flex-direction:column;justify-content:center;animation:qStepIn .45s cubic-bezier(.22,1,.36,1) both}
    @keyframes qStepIn{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
    @keyframes qStepOut{from{opacity:1;transform:translateY(0)}to{opacity:0;transform:translateY(-16px)}}
    .chat-stage.leaving{animation:qStepOut .3s cubic-bezier(.4,0,1,1) both}

    .chat-question{font-family:var(--font-head);font-size:clamp(1.5rem,2.8vw,2rem);font-weight:800;color:var(--text);line-height:1.15;letter-spacing:-.8px;margin-bottom:8px}
    .chat-question em{font-style:normal;color:#c0654a;font-weight:900}
    .chat-hint{font-size:0.82rem;color:var(--text3);margin-bottom:24px;font-weight:500}

    /* Input */
    .chat-input{display:flex;gap:10px;align-items:stretch;margin-bottom:6px}
    .chat-input input{flex:1;height:56px;padding:0 18px;background:rgba(255,250,240,.9);border:1px solid rgba(0,0,0,.15);border-bottom:2px solid #c0654a;font-family:var(--font-body);font-size:1.05rem;font-weight:500;color:var(--text);outline:none;transition:all .22s cubic-bezier(.4,0,.2,1);box-shadow:inset 0 2px 4px rgba(0,0,0,.04),inset 0 1px 0 rgba(255,255,255,.6)}
    .chat-input input::placeholder{color:rgba(26,20,20,.3);font-weight:400}
    .chat-input input:focus{border-color:#c0654a;border-bottom-color:#2c6a54;background:#fff;box-shadow:0 0 0 3px rgba(192,101,74,.15)}
    .chat-input input.has-err{border-color:#c0654a;box-shadow:0 0 0 3px rgba(192,101,74,.12);animation:shake .35s}
    /* Password shell with eye toggle */
    .chat-input-shell{position:relative;flex:1;display:flex}
    .chat-input-shell input{flex:1;padding-right:52px}
    .chat-pw-eye{position:absolute;right:10px;top:50%;transform:translateY(-50%);background:rgba(192,101,74,.08);border:1px solid rgba(192,101,74,.25);color:rgba(26,20,20,.5);cursor:pointer;padding:8px;display:flex;align-items:center;justify-content:center;transition:all .2s;z-index:2}
    .chat-pw-eye:hover{background:#c0654a;border-color:#c0654a;color:#fff}
    .chat-pw-eye svg{width:18px;height:18px}

    /* Logo / image upload — circular preview */
    .chat-logo-drop{display:flex;flex-direction:column;align-items:center;justify-content:center;padding:20px 16px;background:rgba(255,250,240,.7);border:2px dashed rgba(192,101,74,.4);cursor:pointer;transition:all .25s cubic-bezier(.4,0,.2,1);gap:12px;min-height:180px}
    .chat-logo-drop:hover{background:rgba(192,101,74,.06);border-color:#c0654a;transform:translateY(-2px);box-shadow:0 10px 24px rgba(192,101,74,.14)}
    .chat-logo-drop.has-file{border-style:solid;border-color:#4d6530;background:rgba(77,101,48,.06)}
    .chat-logo-preview{width:120px;height:120px;border-radius:50%;background:#2c6a54;display:flex;align-items:center;justify-content:center;color:#fff;overflow:hidden;position:relative;box-shadow:0 12px 28px rgba(0,0,0,.08),0 4px 8px rgba(0,0,0,.15),inset 0 2px 0 rgba(255,255,255,.15);border:3px solid rgba(255,255,255,.6)}
    .chat-logo-drop.has-file .chat-logo-preview{border-color:#4d6530;box-shadow:0 14px 30px rgba(77,101,48,.28),0 4px 8px rgba(0,0,0,.15),inset 0 2px 0 rgba(255,255,255,.2)}
    .chat-logo-preview img{width:100%;height:100%;object-fit:cover}
    .chat-logo-preview svg{width:42px;height:42px;filter:drop-shadow(0 2px 4px rgba(0,0,0,.1))}
    .chat-logo-title{font-family:var(--font-head);font-size:0.92rem;font-weight:800;color:var(--text);letter-spacing:-.1px}
    .chat-logo-sub{font-size:0.76rem;color:var(--text3);font-weight:500}
    .chat-logo-change{font-size:0.72rem;color:#c0654a;font-weight:700;text-decoration:underline;text-underline-offset:2px;cursor:pointer}
    .chat-logo-change:hover{color:#2c6a54}

    /* Expandable chips with "Add your own" */
    .chat-chip-add-wrap{display:flex;gap:8px;align-items:stretch;margin:10px 0 8px;padding:10px 12px;background:rgba(192,101,74,.05);border-left:3px solid #c0654a}
    .chat-chip-add-input{flex:1;height:40px;padding:0 12px;background:#fff;border:1px solid rgba(0,0,0,.15);font-family:var(--font-body);font-size:0.85rem;font-weight:500;color:var(--text);outline:none;transition:all .22s}
    .chat-chip-add-input:focus{border-color:#c0654a;box-shadow:0 0 0 2px rgba(192,101,74,.15)}
    .chat-chip-add-input::placeholder{color:rgba(26,20,20,.32)}
    .chat-chip-add-btn{height:40px;padding:0 14px;color:#FAF9F5;background:linear-gradient(180deg,#c0654a 0%,#c0654a 60%,#c0654a 100%);border:1px solid #c0654a;border-radius:10px;font-family:var(--font-body);font-size:0.72rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;cursor:pointer;transition:all .25s cubic-bezier(.4,0,.2,1);display:inline-flex;align-items:center;gap:5px;box-shadow:0 6px 14px rgba(192,101,74,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.28),inset 0 -1px 0 rgba(0,0,0,.15);text-shadow:0 1px 2px rgba(0,0,0,.35)}
    .chat-chip-add-btn:hover{color:#FAF9F5;transform:translateY(-1px);box-shadow:0 10px 20px rgba(192,101,74,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.28),inset 0 -1px 0 rgba(0,0,0,.18)}
    .chat-chip-add-btn svg{width:13px;height:13px}
    .chat-chip.custom{position:relative;padding-right:28px;border-color:#c0654a;background:rgba(192,101,74,.14);color:var(--text)}
    .chat-chip.custom .chat-chip-remove{position:absolute;right:7px;top:50%;transform:translateY(-50%);width:16px;height:16px;display:inline-flex;align-items:center;justify-content:center;background:rgba(0,0,0,.15);color:var(--text);font-size:0.7rem;font-weight:900;line-height:1;cursor:pointer;transition:all .2s}
    .chat-chip.custom .chat-chip-remove:hover{background:#2c6a54;color:#fff}
    .chat-chip.custom.checked .chat-chip-remove{background:rgba(255,255,255,.25);color:#fff}

    /* Textarea */
    /* E-sign consent step */
    .chat-consent{display:flex;flex-direction:column;gap:14px;margin-bottom:6px}
    .chat-consent-card{padding:16px 18px;background:linear-gradient(180deg,rgba(192,101,74,.08),rgba(192,101,74,.03));border:1px solid rgba(192,101,74,.28);border-left:3px solid #c0654a;position:relative}
    .chat-consent-eye{display:inline-block;font-family:'Plus Jakarta Sans',sans-serif;font-size:.55rem;font-weight:900;letter-spacing:1.6px;text-transform:uppercase;color:#c0654a;background:rgba(192,101,74,.12);padding:3px 9px;margin-bottom:10px;border:1px solid rgba(192,101,74,.3)}
    .chat-consent-card h4{font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;font-weight:900;color:#1a1414;margin:0 0 8px;letter-spacing:-.2px;line-height:1.25}
    .chat-consent-card p{margin:0 0 10px;font-size:.84rem;line-height:1.6;color:#3d2e26}
    .chat-consent-card a{color:#c0654a;font-weight:700;text-decoration:none;border-bottom:1px dashed rgba(192,101,74,.5);transition:all .2s}
    .chat-consent-card a:hover{color:#2c6a54;border-bottom-color:#2c6a54}
    .chat-consent-readall{display:inline-flex;align-items:center;gap:6px;margin-top:6px;padding:6px 12px;background:#fff;border:1px solid rgba(192,101,74,.35);border-bottom:none !important;color:#c0654a !important;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;text-decoration:none;transition:all .2s}
    .chat-consent-readall:hover{background:#c0654a;color:#fff !important;border-color:#c0654a}
    .chat-consent-readall svg{width:12px;height:12px}
    .chat-consent-check{display:flex;align-items:flex-start;gap:10px;padding:12px 14px;background:#FFFEFA;border:1px solid rgba(0,0,0,.12);cursor:pointer;transition:all .18s}
    .chat-consent-check:hover{border-color:#c0654a;background:#fffaf3}
    .chat-consent-check input{position:absolute;opacity:0;pointer-events:none}
    .chat-consent-check-box{width:20px;height:20px;flex-shrink:0;background:#fff;border:1.5px solid rgba(26,20,20,.25);display:inline-flex;align-items:center;justify-content:center;color:#fff;transition:all .18s;margin-top:1px}
    .chat-consent-check-box svg{width:13px;height:13px;opacity:0;transition:opacity .15s}
    .chat-consent-check input:checked + .chat-consent-check-box{background:#2c6a54;border-color:#2c6a54}
    .chat-consent-check input:checked + .chat-consent-check-box svg{opacity:1}
    .chat-consent-check-text{font-size:.86rem;color:#3d2e26;line-height:1.5;font-weight:500}
    .chat-consent-check-text strong{color:#c0654a;font-weight:800}
    .chat-consent-sig{padding:14px 16px;background:#FFFEFA;border:1px solid rgba(192,101,74,.25);border-top:3px solid #c0654a}
    .chat-consent-sig-label{display:block;font-family:'Plus Jakarta Sans',sans-serif;font-size:.65rem;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;color:#c0654a;margin-bottom:8px}
    .chat-consent-sig-label span{font-weight:600;letter-spacing:.5px;text-transform:none;color:rgba(26,20,20,.55);margin-left:6px}
    .chat-consent-sig-input{width:100%;height:46px;padding:0 14px;background:#fff;border:1px solid rgba(0,0,0,.15);border-bottom:2px solid #c0654a;font-family:var(--font-body);font-size:1rem;font-weight:600;color:#1a1414;outline:none;transition:all .22s;box-shadow:inset 0 1px 2px rgba(0,0,0,.04)}
    .chat-consent-sig-input:focus{border-color:#c0654a;background:#fffaf3;box-shadow:0 0 0 3px rgba(192,101,74,.15)}
    .chat-consent-sig-preview{margin-top:10px;padding:18px 16px;background:#fffaf3;border:1px dashed rgba(192,101,74,.4);font-family:'Caveat','Brush Script MT',cursive;font-size:1.85rem;color:rgba(26,20,20,.4);line-height:1;text-align:center;letter-spacing:.5px;min-height:64px;display:flex;align-items:center;justify-content:center;font-weight:600}
    .chat-consent-sig-preview.signed{color:#1a1414;border-color:#2c6a54;background:#fff;text-shadow:0 1px 2px rgba(192,101,74,.18)}
    @media(max-width:600px){
      .chat-consent-card{padding:14px}
      .chat-consent-card h4{font-size:.92rem}
      .chat-consent-card p{font-size:.78rem}
      .chat-consent-sig-preview{font-size:1.5rem}
    }

    .chat-textarea{width:100%;min-height:120px;padding:14px 16px;background:rgba(255,250,240,.9);border:1px solid rgba(0,0,0,.15);border-bottom:2px solid #c0654a;font-family:var(--font-body);font-size:0.95rem;font-weight:500;color:var(--text);outline:none;resize:vertical;transition:all .22s;line-height:1.55;box-shadow:inset 0 2px 4px rgba(0,0,0,.04)}
    .chat-textarea::placeholder{color:rgba(26,20,20,.3)}
    .chat-textarea:focus{border-color:#c0654a;border-bottom-color:#2c6a54;background:#fff;box-shadow:0 0 0 3px rgba(192,101,74,.15)}
    .chat-textarea.has-err{border-color:#c0654a;box-shadow:0 0 0 3px rgba(192,101,74,.12);animation:shake .35s}

    /* File upload widget — typeform style */
    .chat-file-drop{display:flex;flex-direction:column;align-items:center;justify-content:center;padding:32px 24px;background:rgba(255,250,240,.7);border:2px dashed rgba(192,101,74,.4);cursor:pointer;transition:all .25s cubic-bezier(.4,0,.2,1);gap:12px;text-align:center;min-height:160px}
    .chat-file-drop:hover{background:rgba(192,101,74,.08);border-color:#c0654a;transform:translateY(-2px);box-shadow:0 10px 24px rgba(192,101,74,.15)}
    .chat-file-drop.has-file{background:rgba(77,101,48,.08);border-style:solid;border-color:#4d6530}
    .chat-file-icon{width:54px;height:54px;border-radius:50%;background:radial-gradient(circle at 30% 25%,#f5c8a8 0%,#c0654a 35%,#c0654a 65%,#c0654a 100%);border:1px solid rgba(192,101,74,.4);color:#fffbf2;display:flex;align-items:center;justify-content:center;box-shadow:0 10px 22px rgba(192,101,74,.5),0 3px 8px rgba(0,0,0,.1),inset 0 3px 5px rgba(255,255,255,.5),inset 0 -3px 5px rgba(192,101,74,.35),inset 2px 2px 4px rgba(255,255,255,.3);transform:perspective(260px) rotateX(10deg) rotateY(-10deg);transition:transform .35s cubic-bezier(.4,0,.2,1)}
    .chat-file-drop:hover .chat-file-icon{transform:perspective(260px) rotateX(0) rotateY(0) scale(1.06)}
    .chat-file-drop.has-file .chat-file-icon{background:#4d6530;box-shadow:0 10px 22px rgba(77,101,48,.4),0 3px 6px rgba(0,0,0,.18),inset 0 2px 0 rgba(255,255,255,.28),inset 0 -2px 0 rgba(0,0,0,.08)}
    .chat-file-icon svg{width:24px;height:24px;filter:drop-shadow(0 2px 3px rgba(0,0,0,.25))}
    .chat-file-title{font-family:var(--font-head);font-size:0.98rem;font-weight:800;color:var(--text);letter-spacing:-.1px}
    .chat-file-sub{font-size:0.78rem;color:var(--text3);font-weight:500}
    .chat-file-name{font-size:0.85rem;color:#4d6530;font-weight:700;padding:6px 14px;background:rgba(77,101,48,.12);border:1px solid rgba(77,101,48,.3);display:inline-flex;align-items:center;gap:7px}
    .chat-file-name svg{width:13px;height:13px;flex-shrink:0}
    .chat-file-change{font-size:0.72rem;color:#c0654a;font-weight:700;text-decoration:underline;text-underline-offset:2px;cursor:pointer;letter-spacing:.3px}
    .chat-file-change:hover{color:#2c6a54}

    /* Next button row (below input) */
    .chat-next-row{display:flex;justify-content:space-between;align-items:center;margin-top:18px;gap:10px}
    .chat-hint-key{font-size:0.72rem;color:var(--text3);font-weight:600}
    .chat-hint-key kbd{display:inline-block;padding:2px 7px;background:rgba(0,0,0,.08);border:1px solid rgba(0,0,0,.15);font-family:var(--font-body);font-size:0.7rem;font-weight:800;color:var(--text);margin:0 2px}

    .chat-send{height:50px;padding:0 24px;color:#FAF9F5;background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);border:1px solid #2c6a54;border-radius:10px;font-family:var(--font-body);font-size:0.82rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;cursor:pointer;display:inline-flex;align-items:center;gap:8px;transition:all .25s cubic-bezier(.4,0,.2,1);box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15);text-shadow:0 1px 2px rgba(0,0,0,.35);position:relative;overflow:hidden}
    .chat-send::before{content:'';position:absolute;top:0;left:-100%;width:80%;height:100%;background:rgba(255,255,255,.15);transform:skewX(-20deg);transition:left .5s}
    .chat-send:hover:not(:disabled){color:#FAF9F5;transform:translateY(-1px);box-shadow:0 10px 20px rgba(44,106,84,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18)}
    .chat-send:hover:not(:disabled)::before{left:130%}
    .chat-send:disabled{opacity:.55;cursor:not-allowed}
    .chat-send svg{width:15px;height:15px;filter:drop-shadow(0 1px 2px rgba(0,0,0,.1))}

    /* Pincode result */
    .chat-pincode-result{margin-top:12px;padding:12px 14px;border-left:3px solid #4d6530;background:rgba(77,101,48,.1);font-size:0.9rem;color:var(--text);display:flex;align-items:center;gap:9px;font-weight:500;animation:fadeInDown .35s}
    .chat-pincode-result.error{border-left-color:#c0654a;background:rgba(192,101,74,.08);color:#c0654a}
    .chat-pincode-result.loading{border-left-color:#a68a4a;background:rgba(166,138,74,.1);color:#7a6839}
    .chat-pincode-result strong{color:#4d6530;font-family:var(--font-head);font-weight:800}
    .chat-pincode-result.error strong{color:#c0654a}
    .chat-pincode-result svg{width:16px;height:16px;flex-shrink:0}

    /* Duplicate-account result (real-time email/phone check) */
    .chat-dup-result{margin-top:10px;padding:11px 14px;border-left:3px solid #4d6530;background:rgba(77,101,48,.08);font-size:.88rem;color:var(--text);display:flex;align-items:center;gap:9px;font-weight:500;line-height:1.45;animation:fadeInDown .3s}
    .chat-dup-result.loading{border-left-color:#a68a4a;background:rgba(166,138,74,.1);color:#7a6839}
    .chat-dup-result.ok{border-left-color:#2c6a54;background:rgba(44,106,84,.08);color:#2c6a54}
    .chat-dup-result.error{border-left-color:#c0654a;background:rgba(192,101,74,.08);color:#c0654a;font-weight:600}
    .chat-dup-result svg{width:16px;height:16px;flex-shrink:0}

    /* Services chips */
    .chat-chips{display:flex;flex-wrap:wrap;gap:9px;margin:2px 0 8px}
    .chat-chip{display:inline-flex;align-items:center;gap:7px;padding:11px 18px;background:rgba(255,250,240,.8);border:1px solid rgba(0,0,0,.12);cursor:pointer;font-family:var(--font-body);font-size:0.88rem;font-weight:700;color:var(--text2);transition:all .25s cubic-bezier(.4,0,.2,1);box-shadow:0 3px 8px rgba(0,0,0,.05),inset 0 1px 0 rgba(255,255,255,.7);user-select:none;letter-spacing:.2px}
    .chat-chip:hover{border-color:#c0654a;color:var(--text);transform:translateY(-2px);box-shadow:0 6px 12px rgba(192,101,74,.15),inset 0 1px 0 rgba(255,255,255,.8)}
    .chat-chip.checked{background:#c0654a;color:#fff;border-color:#c0654a;box-shadow:0 8px 18px rgba(192,101,74,.4),inset 0 1px 0 rgba(255,255,255,.25),inset 0 -1px 0 rgba(0,0,0,.07);transform:translateY(-1px)}
    .chat-chip-check{width:15px;height:15px;background:rgba(0,0,0,.08);border:1px solid rgba(0,0,0,.15);display:inline-flex;align-items:center;justify-content:center;transition:all .2s}
    .chat-chip.checked .chat-chip-check{background:#fff;border-color:rgba(0,0,0,.07)}
    .chat-chip-check svg{width:10px;height:10px;color:#c0654a;opacity:0;transition:opacity .2s}
    .chat-chip.checked .chat-chip-check svg{opacity:1}

    /* Back + Restart links */
    .chat-footer-links{margin-top:24px;display:flex;justify-content:center;gap:18px;flex-wrap:wrap;padding-top:16px;border-top:1px dashed rgba(0,0,0,.12)}
    .chat-footer-links a{font-size:0.76rem;color:var(--text3);font-weight:600;cursor:pointer;letter-spacing:.3px;transition:color .2s;display:inline-flex;align-items:center;gap:4px}
    .chat-footer-links a:hover{color:#c0654a}

    /* Submitting overlay */
    .chat-submitting{text-align:center;padding:40px 20px;animation:fadeInUp .4s both}
    .chat-submitting svg{width:36px;height:36px;color:#c0654a;margin-bottom:16px}
    .chat-submitting h3{font-family:var(--font-head);font-size:1.3rem;font-weight:800;color:var(--text);margin-bottom:8px;letter-spacing:-.3px}
    .chat-submitting p{font-size:0.92rem;color:var(--text2)}

    @keyframes fadeInDown{from{opacity:0;transform:translateY(-14px)}to{opacity:1;transform:translateY(0)}}
    @keyframes fadeInUp{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}
    @keyframes spin{to{transform:rotate(360deg)}}
    .spin{animation:spin .85s linear infinite}
    .wizard-step{animation:stepIn .45s cubic-bezier(.22,1,.36,1) both}
    @keyframes stepIn{from{opacity:0;transform:translateX(14px)}to{opacity:1;transform:translateX(0)}}
    .divider{height:1px;background:rgba(0,0,0,.1);margin:20px 0}

    @media(max-width:900px){
      .topbar{padding:0 20px}
      .page-body{padding:24px 12px 40px}
      .step-title{font-size:1.5rem}
      .chat-question{font-size:clamp(1.4rem,5.5vw,1.8rem) !important}

      /* Mobile input + button — SAME size for visual balance */
      .chat-input{flex-direction:column;gap:10px;margin-bottom:8px}
      .chat-input input,
      .chat-send,
      .chat-input-shell input{
        width:100% !important;
        height:52px !important;
        box-sizing:border-box !important;
        font-size:1rem !important;
        padding:0 18px !important;
      }
      .chat-input input{
        background:#fff !important;
        border:1.5px solid rgba(192,101,74,.32) !important;
        border-bottom:3px solid #c0654a !important;
        box-shadow:0 4px 12px rgba(192,101,74,.08),inset 0 1px 2px rgba(0,0,0,.04) !important;
        font-weight:600 !important;
        letter-spacing:.2px;
        color:#1a1414 !important;
      }
      .chat-input input::placeholder{
        color:rgba(26,20,20,.38) !important;
        font-weight:500;
      }
      .chat-input input:focus{
        border-color:#c0654a !important;
        border-bottom-width:3px !important;
        background:#fff !important;
        box-shadow:0 0 0 3px rgba(192,101,74,.18),0 8px 18px rgba(192,101,74,.14) !important;
      }
      .chat-input-shell{width:100% !important;flex:none !important}

      /* Mobile button — same height/width/font as input */
      .chat-send{
        justify-content:center;
        font-weight:800 !important;
        letter-spacing:.6px;
        text-transform:uppercase;
        box-shadow:0 4px 12px rgba(44,106,84,.32) !important;
      }
      .chat-send svg{width:16px;height:16px}
      /* Stack hint above the button on mobile */
      .chat-next-row{flex-direction:column;align-items:stretch !important;gap:10px;margin-top:16px}
      .chat-hint-key{order:2;text-align:center;font-size:.72rem;color:rgba(26,20,20,.5)}
      .chat-send{order:1}
      .wizard-card{padding:24px 18px !important;border-radius:0}
      .chat-stage{min-height:auto !important}

      /* Pincode result + textarea also bigger on mobile */
      .chat-textarea{font-size:1rem !important;padding:14px 16px !important;min-height:120px !important}
      .chat-pincode-result{font-size:.92rem !important;padding:12px 14px !important}
    }
    @media(max-width:480px){
      .chat-question{font-size:1.32rem !important;line-height:1.2}
      .chat-hint{font-size:.82rem;margin-bottom:18px;line-height:1.5}
      .chat-input input,
      .chat-send,
      .chat-input-shell input{
        height:50px !important;
        font-size:.96rem !important;
        padding:0 16px !important;
      }
      .wizard-card{padding:22px 14px !important}
      .chat-step-count{font-size:.66rem;margin-bottom:8px}
    }
    @media(max-width:380px){
      .chat-input input,
      .chat-send,
      .chat-input-shell input{
        height:48px !important;
        font-size:.92rem !important;
        padding:0 14px !important;
      }
      .chat-question{font-size:1.2rem !important}
    }
  </style>
</head>
<body class="has-public-rails register-page">
<?php require __DIR__ . '/includes/preloader.php'; ?>

<?php
// Shared public navbar — emits the SAME announcement marquee + .nav-* navbar
// markup that includes/header.php emits, so register page is an exact visual
// clone of the homepage header.
include __DIR__ . '/includes/header.php';
// Fixed left + right sidebars (Live Tenders / Our Vendors)
include __DIR__ . '/includes/public-left-rail.php';
include __DIR__ . '/includes/public-right-rail.php';
?>

<div class="gd-public-shell">
<div class="page-body">
  <div class="wizard-card is-role-step" id="wizardCard">

    <!-- Flash -->
    <?php if ($flash): ?>
    <div class="flash <?= $flash['type'] === 'success' ? 'ok' : 'err' ?>" id="flashMsg">
      <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:15px;height:15px;flex-shrink:0;margin-top:1px"></i>
      <?= e($flash['message']) ?>
    </div>
    <?php endif; ?>

    <!-- SUCCESS -->
    <div class="success-state" id="successState">
      <div class="s-icon">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
      </div>
      <h2 class="s-title">Account <em>Submitted!</em></h2>
      <p class="s-desc">Your account is under review by our team. You'll receive a confirmation email within <strong>24 hours</strong>.</p>
      <a href="<?= APP_URL ?>/index.php" class="btn-go-login">
        <i data-lucide="log-in"></i> Go to Sign In
      </a>
    </div>

    <!-- WIZARD -->
    <div id="wizardWrap">

      <!-- (Old wizard progress retained for compatibility but hidden) -->
      <div class="progress-wrap" id="progressWrap" style="display:none">
        <div class="progress-step active" id="pb1"></div>
        <div class="progress-step" id="pb2"></div>
        <div class="progress-step" id="pb3"></div>
        <div class="progress-step" id="pb4"></div>
        <span class="progress-label" id="progressLabel">Step 1 of 4</span>
      </div>

      <!-- STEP 1: Role -->
      <div id="step1" class="wizard-step">
        <div class="step-head">
          <div class="step-eyebrow">Get Started</div>
          <div class="step-title">Who <em>are you?</em></div>
          <div class="step-sub">Choose your role to begin your GooseDock journey.</div>
        </div>

        <div class="role-grid">
          <div class="role-card <?= $initTab === 'client' ? 'selected' : '' ?>" data-role="client">
            <span class="role-card-flag sage">0% Commission</span>
            <div class="role-card-head">
              <div class="role-card-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
              </div>
              <div class="role-card-head-text">
                <span class="role-card-kicker">For Buyers</span>
                <div class="role-card-title">I'm a Business</div>
              </div>
            </div>
            <p class="role-card-desc">Post tenders, receive bids from verified PSARA agencies.</p>
            <ul class="role-card-feats">
              <li class="role-card-feat">Unlimited free tenders</li>
              <li class="role-card-feat">No subscription</li>
              <li class="role-card-feat">Zero commission</li>
            </ul>
          </div>

          <div class="role-card <?= $initTab === 'agency' ? 'selected' : '' ?>" data-role="agency">
            <span class="role-card-flag gold">Most Active</span>
            <div class="role-card-head">
              <div class="role-card-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
              </div>
              <div>
                <span class="role-card-kicker">For Security Pros</span>
                <div class="role-card-title">I'm an Agency</div>
              </div>
            </div>
            <p class="role-card-desc">Bid on live tenders and grow your security business.</p>
            <ul class="role-card-feats">
              <li class="role-card-feat"><?= NORMAL_BID_LIMIT ?> free bids / month</li>
              <li class="role-card-feat">₹<?= number_format(AGENCY_BID_CREDIT_PRICE) ?> for <?= AGENCY_BID_CREDIT_COUNT ?> bid credits</li>
              <li class="role-card-feat">Premium ₹10L+ tenders</li>
            </ul>
          </div>

          <div class="role-card <?= $initTab === 'vendor' ? 'selected' : '' ?>" data-role="vendor">
            <span class="role-card-flag coral">Get Listed</span>
            <div class="role-card-head">
              <div class="role-card-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 7l3 12h14l3-12"/><path d="M16 7V5a3 3 0 0 0-3-3h-2a3 3 0 0 0-3 3v2"/><path d="M9 12h6"/></svg>
              </div>
              <div>
                <span class="role-card-kicker">For Suppliers</span>
                <div class="role-card-title">I'm a Vendor</div>
              </div>
            </div>
            <p class="role-card-desc">Sell uniforms, gear, or services to security agencies.</p>
            <ul class="role-card-feats">
              <li class="role-card-feat">Public listing page</li>
              <li class="role-card-feat">Agency directory traffic</li>
              <li class="role-card-feat">Featured slots available</li>
            </ul>
          </div>
        </div>

        <div class="wizard-nav">
          <button type="button" class="btn-next" id="btnStep1Next">
            Continue <i data-lucide="arrow-right"></i>
          </button>
        </div>
        <p class="signin-link">Already have an account? <a href="<?= APP_URL ?>/index.php">Sign in →</a></p>
      </div>

    </div><!-- /wizardWrap -->

    <!-- Hidden client form for final typeform submission -->
    <form method="POST" action="<?= APP_URL ?>/api/auth.php" enctype="multipart/form-data" id="formClient" style="display:none">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="register">
      <input type="hidden" name="role" value="client">
      <input type="hidden" name="company_name" id="hc_company">
      <input type="hidden" name="address" id="hc_address">
      <input type="hidden" name="gst_no" id="hc_gst">
      <input type="hidden" name="name" id="hc_name">
      <input type="hidden" name="phone" id="hc_phone">
      <input type="hidden" name="email" id="hc_email">
      <input type="hidden" name="password" id="hc_password">
      <input type="hidden" name="password_confirm" id="hc_password_confirm">
      <input type="hidden" name="agree_terms" value="1">
      <input type="hidden" name="terms_accepted"    id="hc_terms_accepted" value="0">
      <input type="hidden" name="digital_signature" id="hc_digital_signature">
      <input type="file" name="document" id="hc_document_file" accept="<?= UPLOAD_ACCEPT ?>" style="display:none">
    </form>

    <!-- Hidden vendor form for final typeform submission -->
    <form method="POST" action="<?= APP_URL ?>/api/auth.php" enctype="multipart/form-data" id="formVendor" style="display:none">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="register">
      <input type="hidden" name="role" value="vendor">
      <input type="hidden" name="company_name"     id="hv_company">
      <input type="hidden" name="category"         id="hv_category">
      <input type="hidden" name="gst_no"           id="hv_gst">
      <input type="hidden" name="address"          id="hv_address">
      <input type="hidden" name="city"             id="hv_city">
      <input type="hidden" name="state"            id="hv_state">
      <input type="hidden" name="pincode"          id="hv_pincode">
      <input type="hidden" name="experience_years" id="hv_experience">
      <input type="hidden" name="description"      id="hv_description">
      <input type="hidden" name="name"             id="hv_name">
      <input type="hidden" name="phone"            id="hv_phone">
      <input type="hidden" name="email"            id="hv_email">
      <input type="hidden" name="password"         id="hv_password">
      <input type="hidden" name="password_confirm" id="hv_password_confirm">
      <input type="hidden" name="agree_terms" value="1">
      <input type="hidden" name="terms_accepted"    id="hv_terms_accepted" value="0">
      <input type="hidden" name="digital_signature" id="hv_digital_signature">
      <input type="file" name="logo" id="hv_logo_file" accept="image/jpeg,image/png,image/jpg,image/webp" style="display:none">
    </form>

    <!-- ═══ TYPEFORM FLOW (Agency / Client / Vendor) ═══ -->
    <div id="agencyChat" class="agency-chat">

      <!-- Brand header -->
      <div class="chat-brand-head">
        <a href="<?= APP_URL ?>/index.php" class="chat-brand-logo">Goose<em>Dock</em></a>
        <div class="chat-brand-meta">
          <span class="chat-brand-tag" id="chatFormTag">Vendor Registration</span>
          <span class="chat-brand-sub">Tell us about your business · takes ~2 min</span>
        </div>
      </div>

      <!-- Subtle progress dots -->
      <div class="chat-progress" id="chatProgress"></div>
      <div class="chat-step-count" id="chatStepCount"></div>

      <!-- Single-question stage -->
      <div class="chat-stage" id="chatStage"></div>

      <!-- Back / Restart links -->
      <div class="chat-footer-links">
        <a id="chatBackLink" style="display:none"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="12" height="12"><polyline points="15 18 9 12 15 6"/></svg> Previous</a>
        <a onclick="restartAgencyChat()">Change role</a>
      </div>

      <!-- Hidden form for final submission -->
      <form method="POST" action="<?= APP_URL ?>/api/auth.php" enctype="multipart/form-data" id="formAgency" style="display:none">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="register">
        <input type="hidden" name="role" value="agency">
        <input type="hidden" name="company_name" id="ha_company">
        <input type="hidden" name="license_no" id="ha_psara">
        <input type="hidden" name="psara_expiry" id="ha_psara_expiry">
        <input type="hidden" name="gst_no" id="ha_gst">
        <input type="hidden" name="city" id="ha_city">
        <input type="hidden" name="state" id="ha_state">
        <input type="hidden" name="pincode" id="ha_pincode">
        <input type="hidden" name="experience_years" value="1">
        <input type="hidden" name="cities_of_ops" id="ha_cities">
        <input type="hidden" name="address" id="ha_address">
        <input type="hidden" name="name" id="ha_name">
        <input type="hidden" name="phone" id="ha_phone">
        <input type="hidden" name="email" id="ha_email">
        <input type="hidden" name="password" id="ha_password">
        <input type="hidden" name="password_confirm" id="ha_password_confirm">
        <input type="hidden" name="agree_terms" value="1">
        <input type="hidden" name="terms_accepted"    id="ha_terms_accepted" value="0">
        <input type="hidden" name="digital_signature" id="ha_digital_signature">
        <input type="file" name="psara_doc" id="ha_psara_doc_file" accept="<?= UPLOAD_ACCEPT ?>" style="display:none">
        <div id="ha_services_container"></div>
      </form>

    </div><!-- /agency-chat -->

  </div><!-- /wizard-card -->
</div>

<script>
(function () {
  lucide.createIcons();

  /* ── State ─── */
  var role     = '<?= $initTab ?>' || null;
  var curStep  = 1;
  var maxSteps = 4;

  function showStep(n) {
    curStep = n;
    var step1 = document.getElementById('step1');
    if (n === 1 && step1) { step1.style.display = ''; step1.style.animation='none'; step1.offsetHeight; step1.style.animation=''; }
    window.scrollTo({top:0,behavior:'smooth'});
  }

  function req(id, label) {
    var el = document.getElementById(id);
    if (!el) return true;
    var val = (el.tagName === 'SELECT' ? el.value : el.value.trim());
    if (!val) {
      el.focus(); el.classList.add('has-err');
      setTimeout(function(){ el.classList.remove('has-err'); }, 500);
      alert(label + ' is required.');
      return false;
    }
    return true;
  }

  /* ── Role selection ─── */
  document.querySelectorAll('.role-card').forEach(function (card) {
    card.addEventListener('click', function () {
      role = card.dataset.role;
      document.querySelectorAll('.role-card').forEach(function (c) { c.classList.remove('selected'); });
      card.classList.add('selected');
    });
  });

  document.getElementById('btnStep1Next').addEventListener('click', function () {
    if (!role) { alert('Please select a role to continue.'); return; }
    if (role === 'agency')      startAgencyChat();
    else if (role === 'vendor') startVendorChat();
    else                        startClientChat();
  });

  /* Client flow now uses typeform chat — no wizard handlers needed */

  /* ── Success flash → show success state ─── */
  var flash = document.getElementById('flashMsg');
  if (flash && flash.classList.contains('ok')) {
    document.getElementById('wizardWrap').style.display  = 'none';
    document.getElementById('agencyChat').style.display  = 'none';
    document.getElementById('successState').style.display = 'block';
  }

  /* ══════════════════════════════════════════════════════════════ *
   *  ONE-QUESTION-AT-A-TIME FLOW — Client & Agency both           *
   * ══════════════════════════════════════════════════════════════ */

  /* CSRF token + OTP endpoint — used by the email-verification step */
  var __csrfToken    = <?= json_encode(csrfToken()) ?>;
  var __csrfName     = <?= json_encode(CSRF_TOKEN_NAME) ?>;
  var __otpEndpoint  = '<?= APP_URL ?>/api/email_otp.php';
  var __otpVerified  = {};   // map of verified email → true (this session)
  var __otpResendTimer = null;

  var agencyQs = [
    { f:'name',         t:'text',     q:"What's your name?",                   h:"Your full name",                 ph:"Enter your name" },
    { f:'phone',        t:'tel',      q:"Contact number?",                     h:"We'll use this for updates",      ph:"9876543210" },
    { f:'email',        t:'email',    q:"Email address?",                      h:"We'll send the confirmation here",ph:"you@agency.com" },
    { f:'email_otp',    t:'otp',      q:"Verify your email",                   h:"Enter the 6-digit code we just emailed you" },
    { f:'company_name', t:'text',     q:"Agency name?",                        h:"Your registered agency name",     ph:"XYZ Security Pvt. Ltd." },
    { f:'address',      t:'text',     q:"Business address?",                   h:"Street, area, locality",          ph:"Full address" },
    { f:'license_no',   t:'text',     q:"PSARA license number?",               h:"As printed on your certificate (e.g. MH-1234, DL-2789, KA-4521)",  ph:"e.g. MH-1234" },
    { f:'psara_expiry', t:'date',     q:"PSARA license valid upto?",           h:"Expiry date as printed on your certificate" },
    { f:'psara_doc',    t:'file',     q:"Upload PSARA license document",       h:"Optional — PDF, image or doc of your license (max <?= (int)UPLOAD_MAX_MB ?> MB). Only a GooseDock admin can change it later.", optional:true },
    { f:'gst_no',       t:'text',     q:"GST number?",                         h:"Optional — leave blank to skip",  ph:"22AAAAA0000A1Z5", optional:true },
    { f:'pincode',      t:'pincode',  q:"Primary operating pincode?",          h:"We'll auto-detect your city and state", ph:"e.g. 400001" },
    { f:'services',     t:'chips',    q:"Services offered?",                   h:"Pick all that apply",             opts:['Bouncer','Armed Guards','Unarmed Guards','Detective','Event Security','HouseKeeping','VIP Protection'] },
    { f:'password',     t:'password', q:"Set a password",                      h:"Minimum 8 characters",            ph:"Create a secure password" },
    { f:'consent',      t:'consent',  q:"Accept Terms & Conditions",        h:"Required by law (IT Act 2000 + Indian Contract Act 1872) — please read & sign digitally" },
  ];

  var clientQs = [
    { f:'name',         t:'text',     q:"What's your name?",              h:"Your full name",                      ph:"Enter your name" },
    { f:'phone',        t:'tel',      q:"Contact number?",                h:"We'll use this for updates",          ph:"9876543210" },
    { f:'email',        t:'email',    q:"Email address?",                 h:"We'll send the confirmation here",    ph:"you@company.com" },
    { f:'email_otp',    t:'otp',      q:"Verify your email",              h:"Enter the 6-digit code we just emailed you" },
    { f:'company_name', t:'text',     q:"Company or firm name?",          h:"Optional — leave blank if individual",ph:"ABC Pvt. Ltd.", optional:true },
    { f:'gst_no',       t:'text',     q:"GST number?",                    h:"Optional — leave blank to skip",      ph:"22AAAAA0000A1Z5", optional:true },
    { f:'document',     t:'file',     q:"Upload address proof",           h:"Optional — Aadhar, Electricity Bill, or PAN (PDF, image or doc, max <?= (int)UPLOAD_MAX_MB ?> MB). Skip if not handy.", optional:true },
    { f:'address',      t:'text',     q:"Your address?",                  h:"Street, area, city, pincode",         ph:"Full address" },
    { f:'password',     t:'password', q:"Set a password",                 h:"Minimum 8 characters",                ph:"Create a secure password" },
    { f:'consent',      t:'consent',  q:"Accept Terms & Conditions",  h:"Required by law (IT Act 2000 + Indian Contract Act 1872) — please read & sign digitally" },
  ];

  var vendorQs = [
    { f:'name',         t:'text',       q:"What's your name?",           h:"Your full name",                           ph:"Enter your name" },
    { f:'phone',        t:'tel',        q:"Contact number?",             h:"We'll use this for updates",               ph:"9876543210" },
    { f:'email',        t:'email',      q:"Email address?",              h:"We'll send confirmation here",             ph:"you@business.com" },
    { f:'email_otp',    t:'otp',        q:"Verify your email",           h:"Enter the 6-digit code we just emailed you" },
    { f:'company_name', t:'text',       q:"Your business name?",         h:"Public display name on your profile",      ph:"XYZ Security Services" },
    { f:'category',     t:'chips-plus', q:"Which categories best fit your business?", h:"Pick all that apply — or add your own with the + field. You'll be listed under each selected category.",
      opts: <?= $vendorCategoriesJson ?> },
    { f:'logo',         t:'image',      q:"Upload your logo (optional)", h:"Square image (JPG/PNG), max 2 MB — you can add it later from your dashboard", optional:true },
    { f:'address',      t:'text',       q:"Business address?",           h:"Street, area, locality",                   ph:"Full address" },
    { f:'pincode',      t:'pincode',    q:"Operating pincode?",          h:"We'll auto-detect city and state",         ph:"e.g. 400001" },
    { f:'gst_no',       t:'text',       q:"GST number?",                 h:"Optional — leave blank to skip",           ph:"22AAAAA0000A1Z5", optional:true },
    { f:'experience',   t:'text',       q:"Years of experience?",        h:"How long you've been operating",           ph:"e.g. 5" },
    { f:'description',  t:'textarea',   q:"Tell us about your business (optional)", h:"A short description shown on your public profile — you can add this later from your dashboard", ph:"What makes your services stand out? Who do you typically serve?", optional:true },
    { f:'password',     t:'password',   q:"Set a password",              h:"Minimum 8 characters",                     ph:"Create a secure password" },
    { f:'consent',      t:'consent',    q:"Accept Terms & Conditions", h:"Required by law (IT Act 2000 + Indian Contract Act 1872) — please read & sign digitally" },
  ];

  var agencyAnswers = {};
  var curQ = 0;
  var activeFlow = 'agency';  // 'agency' | 'client' | 'vendor'
  var customServices = [];    // Custom user-added services (vendor flow)

  function getQs(){
    if (activeFlow === 'client') return clientQs;
    if (activeFlow === 'vendor') return vendorQs;
    return agencyQs;
  }

  function escapeHtml(s){
    return String(s).replace(/[&<>"']/g, function(c){
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;'}[c];
    });
  }

  function updateChatProgress(){
    var qs = getQs();
    var total = qs.length;
    // Clamp displayed step into valid 1..total range — prevents "9 of 8" when curQ
    // overshoots after the last question is answered.
    var displayed = Math.min(curQ + 1, total);
    var doneIdx   = Math.min(curQ, total);  // for the "done" check on dots

    var prog = document.getElementById('chatProgress');
    prog.innerHTML = '';
    for (var i=0; i<total; i++){
      var d = document.createElement('span');
      d.className = 'chat-dot' + (i<doneIdx?' done':'') + (i===curQ?' active':'');
      prog.appendChild(d);
    }
    var count = document.getElementById('chatStepCount');
    if (count) count.textContent = displayed + ' of ' + total;
    var back = document.getElementById('chatBackLink');
    if (back) back.style.display = curQ > 0 ? 'inline-flex' : 'none';
  }

  function renderQuestion(){
    var stage = document.getElementById('chatStage');
    var qs = getQs();
    var q = qs[curQ];
    var prev = agencyAnswers[q.f] || '';
    var html = '<div class="chat-question">' + escapeHtml(q.q) + '</div>';
    if (q.h) html += '<div class="chat-hint">' + escapeHtml(q.h) + '</div>';

    if (q.t === 'consent'){
      var prevSig = agencyAnswers.digital_signature || agencyAnswers.name || '';
      var prevAcc = agencyAnswers.terms_accepted ? ' checked' : '';
      html += ''
        + '<div class="chat-consent">'
        +   '<div class="chat-consent-card">'
        +     '<div class="chat-consent-eye">Section 16 · IT Act 2000</div>'
        +     '<h4>You\'re entering a legally binding contract</h4>'
        +     '<p>By clicking <strong>I Agree</strong> and signing below, you accept GooseDock\'s <a href="' + window.location.origin + '/terms.php" target="_blank" rel="noopener">Terms of Service</a>, <a href="' + window.location.origin + '/privacy.php" target="_blank" rel="noopener">Privacy Policy</a>, and <a href="' + window.location.origin + '/refund.php" target="_blank" rel="noopener">Refund Policy</a>. Your typed signature, IP address, and timestamp are stored as legally valid evidence per the Information Technology Act, 2000 and Indian Contract Act, 1872.</p>'
        +     '<a href="' + window.location.origin + '/policies.php" target="_blank" rel="noopener" class="chat-consent-readall"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg> Read full policies in new tab</a>'
        +   '</div>'
        +   '<label class="chat-consent-check">'
        +     '<input type="checkbox" id="consentAccept"' + prevAcc + '>'
        +     '<span class="chat-consent-check-box"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>'
        +     '<span class="chat-consent-check-text">I have <strong>read and agree</strong> to the Terms, Privacy &amp; Refund policies. I confirm my acceptance constitutes a valid electronic contract.</span>'
        +   '</label>'
        +   '<div class="chat-consent-sig">'
        +     '<label class="chat-consent-sig-label">Digital Signature <span>(type your full legal name as shown on PSARA / GST / ID)</span></label>'
        +     '<input type="text" id="consentSig" class="chat-consent-sig-input" placeholder="e.g. Rajesh Kumar Sharma" value="' + escapeHtml(prevSig) + '" maxlength="120">'
        +     '<div class="chat-consent-sig-preview" id="consentSigPreview">' + (prevSig ? escapeHtml(prevSig) : '— signature will appear here —') + '</div>'
        +   '</div>'
        + '</div>'
        + '<div class="chat-next-row"><span class="chat-hint-key">Press <kbd>Enter</kbd> after signing</span><button class="chat-send" id="chatSendBtn" disabled>Submit Registration <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg></button></div>';
      stage.innerHTML = html;

      var cb   = document.getElementById('consentAccept');
      var sig  = document.getElementById('consentSig');
      var prev = document.getElementById('consentSigPreview');
      var btn  = document.getElementById('chatSendBtn');
      function refreshConsent(){
        var ok = cb.checked && sig.value.trim().length >= 3;
        btn.disabled = !ok;
        var v = sig.value.trim();
        prev.textContent = v ? v : '— signature will appear here —';
        prev.classList.toggle('signed', !!v);
      }
      cb.addEventListener('change', refreshConsent);
      sig.addEventListener('input', refreshConsent);
      sig.addEventListener('keydown', function(e){ if (e.key === 'Enter' && !btn.disabled) submitAnswer(); });
      btn.addEventListener('click', submitAnswer);
      refreshConsent();
      setTimeout(function(){ sig.focus(); if (sig.value) sig.setSelectionRange(sig.value.length, sig.value.length); }, 60);

    } else if (q.t === 'otp'){
      var emailForOtp = (agencyAnswers.email || '').trim();
      html += '<div style="font-family:Inter,sans-serif;font-size:.86rem;color:rgba(26,20,20,.65);margin-bottom:6px">Code sent to <strong style="color:#2c6a54">' + escapeHtml(emailForOtp || 'your email') + '</strong></div>';
      html += '<div class="chat-input"><input type="text" id="chatInput" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="------" value="" style="text-align:center;letter-spacing:14px;font-family:Inter,monospace;font-size:22px;font-weight:800" autofocus></div>';
      html += '<div id="otpStatus" class="chat-dup-result" style="display:none"></div>';
      html += '<div class="chat-next-row" style="justify-content:space-between;gap:12px;flex-wrap:wrap">'
            +   '<button type="button" id="otpResendBtn" class="chat-back-link" style="background:none;border:0;cursor:pointer;font-family:inherit">Resend code <span id="otpResendTimer"></span></button>'
            +   '<button class="chat-send" id="chatSendBtn">Verify <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg></button>'
            + '</div>';
      stage.innerHTML = html;
      var inpOtp = document.getElementById('chatInput');
      inpOtp.addEventListener('input', function(){
        var cleaned = inpOtp.value.replace(/\D+/g, '').slice(0, 6);
        if (cleaned !== inpOtp.value) inpOtp.value = cleaned;
      });
      inpOtp.addEventListener('keydown', function(e){ if (e.key === 'Enter') submitAnswer(); });
      document.getElementById('chatSendBtn').addEventListener('click', submitAnswer);
      document.getElementById('otpResendBtn').addEventListener('click', function(){
        sendOtpCode(emailForOtp, true);
      });
      // Fire an initial send (unless we already have an unexpired send pending)
      if (!emailForOtp){
        showOtpStatus('error', 'No email captured. Go back and enter your email.');
      } else if (__otpVerified[emailForOtp]){
        showOtpStatus('ok', 'Email already verified — press Verify to continue.');
      } else {
        sendOtpCode(emailForOtp, false);
      }
      setTimeout(function(){ inpOtp.focus(); }, 60);

    } else if (q.t === 'chips'){
      var isSingle = !!q.single;
      var prevVal  = agencyAnswers[q.f];
      html += '<div class="chat-chips" id="chipList">';
      q.opts.forEach(function(o){
        var isPicked = isSingle
          ? (typeof prevVal === 'string' ? prevVal === o : (Array.isArray(prevVal) && prevVal[0] === o))
          : (Array.isArray(prevVal) && prevVal.indexOf(o) > -1);
        var sel = isPicked ? ' checked' : '';
        html += '<span class="chat-chip'+sel+'" data-val="'+escapeHtml(o)+'"><span class="chat-chip-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span> '+escapeHtml(o)+'</span>';
      });
      html += '</div>';
      var hintLabel = isSingle ? 'Pick one' : 'Select one or more';
      html += '<div class="chat-next-row"><span class="chat-hint-key">'+hintLabel+'</span><button class="chat-send" id="chatSendBtn">Next <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg></button></div>';
      stage.innerHTML = html;
      document.querySelectorAll('.chat-chip').forEach(function(c){
        c.addEventListener('click', function(){
          if (isSingle){
            document.querySelectorAll('.chat-chip').forEach(function(x){ x.classList.remove('checked'); });
            c.classList.add('checked');
          } else {
            c.classList.toggle('checked');
          }
        });
      });
      document.getElementById('chatSendBtn').addEventListener('click', submitAnswer);

    } else if (q.t === 'pincode'){
      html += '<div class="chat-input"><input type="text" id="chatInput" inputmode="numeric" maxlength="6" placeholder="'+escapeHtml(q.ph)+'" value="'+escapeHtml(prev)+'" autofocus></div>';
      html += '<div id="pincodeResult" style="display:none"></div>';
      html += '<div class="chat-next-row"><span class="chat-hint-key">Press <kbd>Enter</kbd> to continue</span><button class="chat-send" id="chatSendBtn" disabled>Next <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg></button></div>';
      stage.innerHTML = html;
      var inp = document.getElementById('chatInput');
      var btn = document.getElementById('chatSendBtn');
      var res = document.getElementById('pincodeResult');
      inp.addEventListener('input', function(){
        var v = inp.value.replace(/\D/g, '').slice(0,6);
        inp.value = v;
        if (v.length === 6){ lookupPincode(v); }
        else { res.style.display = 'none'; btn.disabled = true; }
      });
      inp.addEventListener('keydown', function(e){ if (e.key === 'Enter' && !btn.disabled) submitAnswer(); });
      btn.addEventListener('click', submitAnswer);
      if (prev.length === 6) lookupPincode(prev);

    } else if (q.t === 'image'){
      var imgInput = document.getElementById('hv_logo_file');
      var hasFile = imgInput && imgInput.files && imgInput.files[0];
      var previewSrc = hasFile ? URL.createObjectURL(imgInput.files[0]) : '';
      html += '<div class="chat-logo-drop'+(hasFile?' has-file':'')+'" id="chatLogoDrop">';
      html += '<div class="chat-logo-preview">';
      if (hasFile){
        html += '<img src="'+previewSrc+'" alt="Logo">';
      } else {
        html += '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>';
      }
      html += '</div>';
      if (hasFile){
        html += '<div class="chat-logo-title">Logo uploaded</div>';
        html += '<div class="chat-logo-sub">'+escapeHtml(imgInput.files[0].name)+' · '+(imgInput.files[0].size/1024).toFixed(1)+' KB</div>';
        html += '<span class="chat-logo-change" id="chatLogoChange">Choose a different image</span>';
      } else {
        html += '<div class="chat-logo-title">Click to upload logo</div>';
        html += '<div class="chat-logo-sub">JPG or PNG · max 2 MB · square works best</div>';
      }
      html += '</div>';
      var btnLabel = hasFile ? 'Next' : (q.optional ? 'Skip for now' : 'Next');
      var btnDisabled = (hasFile || q.optional) ? '' : ' disabled';
      html += '<div class="chat-next-row"><span class="chat-hint-key">Shown publicly on your profile</span><button class="chat-send" id="chatSendBtn"'+btnDisabled+'>'+btnLabel+' <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg></button></div>';
      stage.innerHTML = html;
      var drop = document.getElementById('chatLogoDrop');
      var fi = document.getElementById('hv_logo_file');
      drop.addEventListener('click', function(e){
        e.stopPropagation();
        fi.click();
      });
      var changeLink = document.getElementById('chatLogoChange');
      if (changeLink) changeLink.addEventListener('click', function(e){ e.stopPropagation(); fi.click(); });
      fi.onchange = function(){
        var f = fi.files && fi.files[0];
        if (f){
          if (f.size > 2 * 1024 * 1024){ alert('Logo must be under 2 MB.'); fi.value = ''; return; }
          if (!/^image\//.test(f.type)){ alert('Please upload an image file.'); fi.value = ''; return; }
          renderQuestion();
        }
      };
      document.getElementById('chatSendBtn').addEventListener('click', submitAnswer);

    } else if (q.t === 'textarea'){
      html += '<textarea class="chat-textarea" id="chatInput" placeholder="'+escapeHtml(q.ph||'')+'" maxlength="500" rows="5" autofocus>'+escapeHtml(prev)+'</textarea>';
      html += '<div class="chat-next-row"><span class="chat-hint-key">Press <kbd>Ctrl+Enter</kbd> to continue · <span id="chatCharCount">0</span>/300</span><button class="chat-send" id="chatSendBtn">Next <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg></button></div>';
      stage.innerHTML = html;
      var ta = document.getElementById('chatInput');
      var cc = document.getElementById('chatCharCount');
      function updateCount(){ if (cc) cc.textContent = ta.value.length; }
      ta.addEventListener('input', updateCount);
      updateCount();
      ta.addEventListener('keydown', function(e){ if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) submitAnswer(); });
      document.getElementById('chatSendBtn').addEventListener('click', submitAnswer);
      setTimeout(function(){ ta.focus(); }, 60);

    } else if (q.t === 'chips-plus'){
      // Per-field custom-options bucket so categories don't bleed into services and vice-versa
      if (!window.__gdCustomByField) window.__gdCustomByField = {};
      if (!window.__gdCustomByField[q.f]) window.__gdCustomByField[q.f] = [];
      var customForField = window.__gdCustomByField[q.f];
      var addLabel  = (q.f === 'category') ? 'category' : 'service';
      var addPlaceholder = (q.f === 'category') ? 'Add your own category (e.g. Drone Repair)' : 'Add your own service (e.g. Drone Surveillance)';

      html += '<div class="chat-chips" id="chipList">';
      q.opts.forEach(function(o){
        var sel = (agencyAnswers[q.f] || []).indexOf(o) > -1 ? ' checked' : '';
        html += '<span class="chat-chip'+sel+'" data-val="'+escapeHtml(o)+'"><span class="chat-chip-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span> '+escapeHtml(o)+'</span>';
      });
      // Render this field's custom additions only
      customForField.forEach(function(o){
        var sel = (agencyAnswers[q.f] || []).indexOf(o) > -1 ? ' checked' : '';
        html += '<span class="chat-chip custom'+sel+'" data-val="'+escapeHtml(o)+'"><span class="chat-chip-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span> '+escapeHtml(o)+'<span class="chat-chip-remove" data-rem="'+escapeHtml(o)+'" title="Remove">✕</span></span>';
      });
      html += '</div>';
      html += '<div class="chat-chip-add-wrap"><input type="text" class="chat-chip-add-input" id="customChipInput" placeholder="'+escapeHtml(addPlaceholder)+'" maxlength="40"><button type="button" class="chat-chip-add-btn" id="customChipBtn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg> Add</button></div>';
      html += '<div class="chat-next-row"><span class="chat-hint-key">Select one or more · add custom with <kbd>+</kbd></span><button class="chat-send" id="chatSendBtn">Next <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg></button></div>';
      stage.innerHTML = html;
      function bindChipEvents(){
        document.querySelectorAll('.chat-chip').forEach(function(c){
          c.onclick = function(e){
            // Don't toggle if clicking the remove button
            if (e.target.closest('.chat-chip-remove')) return;
            c.classList.toggle('checked');
          };
        });
        document.querySelectorAll('.chat-chip-remove').forEach(function(r){
          r.onclick = function(e){
            e.stopPropagation();
            var val = r.dataset.rem;
            window.__gdCustomByField[q.f] = (window.__gdCustomByField[q.f] || []).filter(function(s){ return s !== val; });
            if (agencyAnswers[q.f]) agencyAnswers[q.f] = agencyAnswers[q.f].filter(function(s){ return s !== val; });
            renderQuestion();
          };
        });
      }
      bindChipEvents();
      function addCustomService(){
        var ci = document.getElementById('customChipInput');
        var v = ci.value.trim();
        if (!v) return;
        var bucket = (window.__gdCustomByField && window.__gdCustomByField[q.f]) || [];
        // Avoid duplicates (case-insensitive)
        var existing = q.opts.concat(bucket).map(function(s){ return s.toLowerCase(); });
        if (existing.indexOf(v.toLowerCase()) > -1){
          ci.classList.add('has-err');
          setTimeout(function(){ ci.classList.remove('has-err'); }, 500);
          return;
        }
        if (!window.__gdCustomByField) window.__gdCustomByField = {};
        if (!window.__gdCustomByField[q.f]) window.__gdCustomByField[q.f] = [];
        window.__gdCustomByField[q.f].push(v);
        // Auto-check the newly added one
        if (!agencyAnswers[q.f]) agencyAnswers[q.f] = [];
        agencyAnswers[q.f].push(v);
        ci.value = '';
        renderQuestion();
      }
      document.getElementById('customChipBtn').addEventListener('click', addCustomService);
      document.getElementById('customChipInput').addEventListener('keydown', function(e){
        if (e.key === 'Enter'){ e.preventDefault(); addCustomService(); }
      });
      document.getElementById('chatSendBtn').addEventListener('click', submitAnswer);

    } else if (q.t === 'file'){
      var fileInputId = (q.f === 'psara_doc') ? 'ha_psara_doc_file' : 'hc_document_file';
      var fileInput = document.getElementById(fileInputId);
      var existingName = fileInput && fileInput.files && fileInput.files[0] ? fileInput.files[0].name : '';
      html += '<div class="chat-file-drop'+(existingName?' has-file':'')+'" id="chatFileDrop">';
      if (existingName){
        html += '<div class="chat-file-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></div>';
        html += '<div class="chat-file-title">File attached</div>';
        html += '<div class="chat-file-name"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg> '+escapeHtml(existingName)+'</div>';
        html += '<span class="chat-file-change" id="chatFileChange">Choose a different file</span>';
      } else {
        html += '<div class="chat-file-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg></div>';
        html += '<div class="chat-file-title">Click to choose file</div>';
        html += '<div class="chat-file-sub">' + (q.optional ? 'Optional · PDF, image or doc · max <?= (int)UPLOAD_MAX_MB ?> MB' : 'PDF, image or doc · max <?= (int)UPLOAD_MAX_MB ?> MB') + '</div>';
      }
      html += '</div>';
      // For optional fields, the Next button is always enabled and shows "Skip" until a file is picked.
      var btnDisabled = (existingName || q.optional) ? '' : ' disabled';
      var btnLabel    = (!existingName && q.optional) ? 'Skip' : 'Next';
      html += '<div class="chat-next-row"><span class="chat-hint-key">Accepted: PDF, JPG, PNG' + (q.optional ? ' · Optional' : '') + '</span><button class="chat-send" id="chatSendBtn"' + btnDisabled + '>' + btnLabel + ' <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg></button></div>';
      stage.innerHTML = html;
      var drop = document.getElementById('chatFileDrop');
      var fi = document.getElementById(fileInputId);
      drop.addEventListener('click', function(e){
        // Don't bubble from the "change" link
        e.stopPropagation();
        fi.click();
      });
      var changeLink = document.getElementById('chatFileChange');
      if (changeLink) changeLink.addEventListener('click', function(e){ e.stopPropagation(); fi.click(); });
      fi.onchange = function(){
        var f = fi.files && fi.files[0];
        if (f){
          if (f.size > <?= (int)UPLOAD_MAX_MB ?> * 1024 * 1024){
            alert('File must be under <?= (int)UPLOAD_MAX_MB ?> MB.');
            fi.value = '';
            return;
          }
          // Re-render to show filename
          renderQuestion();
        }
      };
      document.getElementById('chatSendBtn').addEventListener('click', submitAnswer);
    } else {
      var inputType = q.t === 'password' ? 'password' : (q.t === 'tel' ? 'tel' : (q.t === 'email' ? 'email' : (q.t === 'date' ? 'date' : 'text')));
      var prevVal = q.t === 'password' ? '' : prev;
      if (q.t === 'password') {
        html += '<div class="chat-input"><div class="chat-input-shell"><input type="password" id="chatInput" placeholder="'+escapeHtml(q.ph)+'" value="'+escapeHtml(prevVal)+'" autofocus><button type="button" id="chatPwEye" class="chat-pw-eye" aria-label="Show password"><svg id="chatPwEyeIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg></button></div></div>';
      } else {
        var minAttr = q.t === 'date' ? ' min="'+(new Date()).toISOString().slice(0,10)+'"' : '';
        var telAttr = q.t === 'tel'  ? ' inputmode="numeric" pattern="[0-9]{10}" maxlength="10"' : '';
        var telPh   = q.t === 'tel'  ? '10-digit mobile number' : (q.ph || '');
        html += '<div class="chat-input"><input type="'+inputType+'" id="chatInput" placeholder="'+escapeHtml(q.t === 'tel' ? telPh : (q.ph||''))+'" value="'+escapeHtml(prevVal)+'"'+minAttr+telAttr+' autofocus></div>';
      }
      // Real-time duplicate-account result slot (only used for email/tel)
      if (q.t === 'email' || q.t === 'tel'){
        html += '<div id="chatDupResult" class="chat-dup-result" style="display:none"></div>';
      }
      html += '<div class="chat-next-row"><span class="chat-hint-key">Press <kbd>Enter</kbd> to continue</span><button class="chat-send" id="chatSendBtn">Next <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg></button></div>';
      stage.innerHTML = html;
      var inp = document.getElementById('chatInput');
      inp.addEventListener('keydown', function(e){ if (e.key === 'Enter') submitAnswer(); });
      document.getElementById('chatSendBtn').addEventListener('click', submitAnswer);

      // Phone input — only allow digits, exactly 10
      if (q.t === 'tel'){
        inp.addEventListener('input', function(){
          var cleaned = inp.value.replace(/\D+/g, '').slice(0, 10);
          if (cleaned !== inp.value) inp.value = cleaned;
        });
      }

      // Debounced live duplicate-account check for email/tel fields
      if (q.t === 'email' || q.t === 'tel'){
        attachDupCheck(inp, q.t);
        // If user is navigating back to a previously-entered value, validate it once
        if (prevVal) runDupCheck(inp, q.t, prevVal);
      }
      // Password eye toggle
      var eyeBtn = document.getElementById('chatPwEye');
      if (eyeBtn) {
        eyeBtn.addEventListener('click', function(){
          var showing = inp.type === 'text';
          inp.type = showing ? 'password' : 'text';
          var icon = document.getElementById('chatPwEyeIcon');
          if (showing) {
            icon.innerHTML = '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>';
          } else {
            icon.innerHTML = '<path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" y1="2" x2="22" y2="22"/>';
          }
          inp.focus();
        });
      }
      setTimeout(function(){ inp.focus(); }, 60);
    }

    updateChatProgress();
  }

  // ── Email OTP (2-step verification) ─────────────────────────────────
  function showOtpStatus(kind, msg){
    var el = document.getElementById('otpStatus');
    if (!el) return;
    el.style.display = 'flex';
    el.className = 'chat-dup-result ' + (kind === 'ok' ? 'ok' : (kind === 'loading' ? 'loading' : 'error'));
    var icon = '';
    if (kind === 'ok')       icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
    else if (kind === 'loading') icon = '<svg class="spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>';
    else icon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
    el.innerHTML = icon + ' <span>' + msg + '</span>';
  }
  function startResendCountdown(seconds){
    var btn   = document.getElementById('otpResendBtn');
    var timer = document.getElementById('otpResendTimer');
    if (!btn || !timer) return;
    clearInterval(__otpResendTimer);
    var remaining = seconds;
    btn.disabled = true;
    btn.style.opacity = '0.55';
    btn.style.cursor  = 'not-allowed';
    timer.textContent = ' (' + remaining + 's)';
    __otpResendTimer = setInterval(function(){
      remaining -= 1;
      if (remaining <= 0){
        clearInterval(__otpResendTimer);
        btn.disabled = false;
        btn.style.opacity = '';
        btn.style.cursor  = '';
        timer.textContent = '';
      } else {
        timer.textContent = ' (' + remaining + 's)';
      }
    }, 1000);
  }
  function sendOtpCode(email, isResend){
    if (!email){ showOtpStatus('error', 'Email is missing.'); return; }
    showOtpStatus('loading', isResend ? 'Sending a fresh code…' : 'Sending verification code…');
    var body = new FormData();
    body.append(__csrfName, __csrfToken);
    body.append('action', 'send');
    body.append('email',  email);
    fetch(__otpEndpoint, { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function(r){ return r.json(); })
      .then(function(d){
        if (d && d.ok){
          showOtpStatus('ok', isResend ? 'New code sent. Check your inbox.' : 'Code sent. Check your inbox (and spam folder).');
          startResendCountdown(d.resend_in || 60);
        } else if (d && d.retry_in){
          // A code was already sent recently — keep the user on track, don't alarm them.
          showOtpStatus('ok', 'Code already sent to your inbox. Enter it below to continue.');
          startResendCountdown(d.retry_in);
        } else {
          showOtpStatus('error', (d && d.error) || 'Could not send code. Try again.');
        }
      })
      .catch(function(){ showOtpStatus('error', 'Network error. Please try again.'); });
  }
  function verifyOtpCode(email, code, onSuccess){
    showOtpStatus('loading', 'Verifying…');
    var body = new FormData();
    body.append(__csrfName, __csrfToken);
    body.append('action', 'verify');
    body.append('email',  email);
    body.append('code',   code);
    fetch(__otpEndpoint, { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function(r){ return r.json(); })
      .then(function(d){
        if (d && d.ok){
          __otpVerified[email] = true;
          showOtpStatus('ok', 'Email verified.');
          onSuccess();
        } else {
          showOtpStatus('error', (d && d.error) || 'Incorrect or expired code.');
        }
      })
      .catch(function(){ showOtpStatus('error', 'Network error. Please try again.'); });
  }

  // ── Real-time duplicate-account check (email / phone) ─────────────
  var __dupTimer = null;
  var __dupSeq   = 0;       // sequence id so stale responses can't overwrite a newer answer
  function attachDupCheck(inp, kind){
    inp.addEventListener('input', function(){
      clearTimeout(__dupTimer);
      // Optimistically clear the previous result while typing
      var res = document.getElementById('chatDupResult');
      if (res){ res.style.display = 'none'; res.className = 'chat-dup-result'; res.innerHTML = ''; }
      inp.dataset.gdDup = '0';
      __dupTimer = setTimeout(function(){ runDupCheck(inp, kind, inp.value); }, 450);
    });
    inp.addEventListener('blur', function(){
      clearTimeout(__dupTimer);
      runDupCheck(inp, kind, inp.value);
    });
  }
  function runDupCheck(inp, kind, raw){
    var val = (raw || '').trim();
    var res = document.getElementById('chatDupResult');
    if (!res) return;
    // Don't waste a request on values that obviously aren't valid yet
    if (!val){ res.style.display = 'none'; inp.dataset.gdDup = '0'; return; }
    if (kind === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)){ res.style.display = 'none'; inp.dataset.gdDup = '0'; return; }
    if (kind === 'tel'){
      var digits = val.replace(/\D/g,'');
      if (digits.length < 10){ res.style.display = 'none'; inp.dataset.gdDup = '0'; return; }
    }
    var mySeq = ++__dupSeq;
    res.className = 'chat-dup-result loading';
    res.style.display = 'flex';
    res.innerHTML = '<svg class="spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg> Checking…';
    var qs = kind === 'email' ? ('email=' + encodeURIComponent(val)) : ('phone=' + encodeURIComponent(val));
    fetch('<?= APP_URL ?>/api/check_account.php?' + qs, { credentials: 'same-origin' })
      .then(function(r){ return r.json(); })
      .then(function(data){
        if (mySeq !== __dupSeq) return;  // a newer request supersedes this one
        if (!data || !data.ok){
          res.style.display = 'none';
          inp.dataset.gdDup = '0';
          return;
        }
        if (data.exists){
          res.className = 'chat-dup-result error';
          inp.dataset.gdDup = '1';
          var label  = kind === 'email' ? 'email' : 'phone number';
          res.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg> <span>An account with this ' + label + ' already exists. <a href="<?= APP_URL ?>/login.php" style="color:#c0654a;font-weight:800;text-decoration:underline">Log in instead</a> or use a different ' + label + '.</span>';
        } else {
          res.className = 'chat-dup-result ok';
          inp.dataset.gdDup = '0';
          res.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg> <span>Available — looks good.</span>';
        }
      })
      .catch(function(){
        if (mySeq !== __dupSeq) return;
        // Soft-fail: hide the bubble and let server-side validation be the safety net
        res.style.display = 'none';
        inp.dataset.gdDup = '0';
      });
  }

  function lookupPincode(pin){
    var res = document.getElementById('pincodeResult');
    var btn = document.getElementById('chatSendBtn');
    res.className = 'chat-pincode-result loading';
    res.style.display = 'flex';
    res.innerHTML = '<svg class="spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg> Looking up pincode…';
    btn.disabled = true;
    fetch('<?= APP_URL ?>/api/pincode.php?code=' + pin)
      .then(function(r){ return r.json(); })
      .then(function(data){
        if (data && data[0] && data[0].Status === 'Success' && data[0].PostOffice && data[0].PostOffice.length){
          var po = data[0].PostOffice[0];
          agencyAnswers.city  = po.District;
          agencyAnswers.state = po.State;
          agencyAnswers.pincode = pin;
          res.className = 'chat-pincode-result';
          res.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 10c0 7-8 13-8 13s-8-6-8-13a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg> <span><strong>'+escapeHtml(po.District)+'</strong>, '+escapeHtml(po.State)+'</span>';
          btn.disabled = false;
        } else {
          res.className = 'chat-pincode-result error';
          res.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg> Invalid pincode — please check and try again.';
          btn.disabled = true;
        }
      })
      .catch(function(){
        res.className = 'chat-pincode-result error';
        res.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/></svg> Network error — unable to verify PIN Code. Please check your connection and try again.';
        btn.disabled = true;
      });
  }

  function goToQuestion(n){
    var stage = document.getElementById('chatStage');
    stage.classList.add('leaving');
    setTimeout(function(){
      curQ = n;
      stage.classList.remove('leaving');
      renderQuestion();
    }, 250);
  }

  function submitAnswer(){
    var qs = getQs();
    var q = qs[curQ];

    if (q.t === 'consent'){
      var cb = document.getElementById('consentAccept');
      var sig = document.getElementById('consentSig');
      var sigVal = (sig && sig.value || '').trim();
      if (!cb || !cb.checked){ alert('Please tick the agreement checkbox to continue.'); return; }
      if (sigVal.length < 3){ alert('Please type your full legal name as your digital signature.'); if (sig) sig.focus(); return; }
      agencyAnswers.terms_accepted    = 1;
      agencyAnswers.digital_signature = sigVal;
    } else if (q.t === 'otp'){
      var emailForOtp = (agencyAnswers.email || '').trim();
      if (!emailForOtp){ showOtpStatus('error', 'Email is missing — go back one step.'); return; }
      // Already verified in this session (user re-entered the step)? Skip ahead.
      if (__otpVerified[emailForOtp]){
        agencyAnswers[q.f] = '1';
        if (curQ + 1 >= getQs().length) finalSubmit();
        else goToQuestion(curQ + 1);
        return;
      }
      var inpOtp = document.getElementById('chatInput');
      var code   = (inpOtp ? inpOtp.value : '').replace(/\D+/g, '');
      if (code.length !== 6){
        if (inpOtp){ inpOtp.classList.add('has-err'); inpOtp.focus(); setTimeout(function(){ inpOtp.classList.remove('has-err'); }, 500); }
        showOtpStatus('error', 'Enter the 6-digit code.');
        return;
      }
      verifyOtpCode(emailForOtp, code, function(){
        agencyAnswers[q.f] = '1';
        if (curQ + 1 >= getQs().length) finalSubmit();
        else goToQuestion(curQ + 1);
      });
      return;  // async — do not fall through to default advancement
    } else if (q.t === 'file'){
      var fileInputId = (q.f === 'psara_doc') ? 'ha_psara_doc_file' : 'hc_document_file';
      var fi = document.getElementById(fileInputId);
      if ((!fi.files || !fi.files[0]) && !q.optional){
        alert(q.f === 'psara_doc' ? 'Please upload your PSARA license document to continue.' : 'Please upload your address proof to continue.');
        return;
      }
      // Optional file uploads — proceed even without a file
    } else if (q.t === 'image'){
      var fi = document.getElementById('hv_logo_file');
      if ((!fi.files || !fi.files[0]) && !q.optional){
        alert('Please upload your logo to continue.');
        return;
      }
      // Optional — allow proceeding even without a file
    } else if (q.t === 'textarea'){
      var ta = document.getElementById('chatInput');
      var val = ta.value.trim();
      if (!val && !q.optional){
        ta.classList.add('has-err'); ta.focus();
        setTimeout(function(){ ta.classList.remove('has-err'); }, 500);
        return;
      }
      agencyAnswers[q.f] = val;
    } else if (q.t === 'chips' || q.t === 'chips-plus'){
      // If the user typed a custom value but forgot to click "+ Add", flush it now
      if (q.t === 'chips-plus'){
        var pendingInp = document.getElementById('customChipInput');
        if (pendingInp && pendingInp.value.trim()){
          var pendingVal = pendingInp.value.trim();
          if (!window.__gdCustomByField) window.__gdCustomByField = {};
          if (!window.__gdCustomByField[q.f]) window.__gdCustomByField[q.f] = [];
          var allExisting = q.opts.concat(window.__gdCustomByField[q.f]).map(function(s){ return s.toLowerCase(); });
          if (allExisting.indexOf(pendingVal.toLowerCase()) === -1){
            window.__gdCustomByField[q.f].push(pendingVal);
            // Create a checked chip in the DOM so the selector below picks it up
            var chipList = document.getElementById('chipList');
            if (chipList){
              var span = document.createElement('span');
              span.className = 'chat-chip custom checked';
              span.setAttribute('data-val', pendingVal);
              span.innerHTML = '<span class="chat-chip-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span> ';
              span.appendChild(document.createTextNode(pendingVal));
              chipList.appendChild(span);
            }
          }
          pendingInp.value = '';
        }
      }
      var checked = document.querySelectorAll('.chat-chip.checked');
      if (checked.length === 0){
        alert('Please select at least one ' + (q.f === 'category' ? 'category' : 'service') + '.');
        return;
      }
      var picks = Array.from(checked).map(function(c){ return c.dataset.val; });
      agencyAnswers[q.f] = q.single ? picks[0] : picks;
    } else {
      var inp = document.getElementById('chatInput');
      if (!inp) return;
      var val = inp.value.trim();

      if (!val && !q.optional){
        inp.classList.add('has-err'); inp.focus();
        setTimeout(function(){ inp.classList.remove('has-err'); }, 500);
        return;
      }
      if (q.t === 'email' && val && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)){
        inp.classList.add('has-err'); inp.focus();
        setTimeout(function(){ inp.classList.remove('has-err'); }, 500);
        return;
      }
      if (q.t === 'date' && val){
        var today = new Date(); today.setHours(0,0,0,0);
        var picked = new Date(val);
        if (isNaN(picked.getTime()) || picked < today){
          inp.classList.add('has-err'); inp.focus();
          alert('Please pick a valid future date — the license expiry date must be in the future.');
          setTimeout(function(){ inp.classList.remove('has-err'); }, 500);
          return;
        }
      }
      if (q.t === 'tel' && val && !/^[0-9]{10}$/.test(val)){
        inp.classList.add('has-err'); inp.focus();
        setTimeout(function(){ inp.classList.remove('has-err'); }, 500);
        alert('Please enter a valid 10-digit mobile number (digits only).');
        return;
      }
      // Block on duplicate email/phone (real-time check already showed the message)
      if ((q.t === 'email' || q.t === 'tel') && inp.dataset.gdDup === '1'){
        inp.classList.add('has-err'); inp.focus();
        setTimeout(function(){ inp.classList.remove('has-err'); }, 500);
        return;
      }
      // If the email value changed, drop any prior OTP verification — user must re-verify.
      if (q.t === 'email' && val !== (agencyAnswers.email || '')){
        __otpVerified = {};
      }
      if (q.t === 'password' && val.length < 8){
        inp.classList.add('has-err'); inp.focus();
        setTimeout(function(){ inp.classList.remove('has-err'); }, 500);
        return;
      }
      if (q.t === 'pincode' && val.length !== 6){
        inp.classList.add('has-err'); inp.focus();
        setTimeout(function(){ inp.classList.remove('has-err'); }, 500);
        return;
      }

      agencyAnswers[q.f] = val;
    }

    if (curQ + 1 >= getQs().length){
      finalSubmit();
    } else {
      goToQuestion(curQ + 1);
    }
  }

  function finalSubmit(){
    var stage = document.getElementById('chatStage');
    stage.innerHTML = '<div class="chat-submitting"><svg class="spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg><h3>Creating your account…</h3><p>Hang tight, we\'re submitting your registration.</p></div>';
    curQ = getQs().length;
    updateChatProgress();

    if (activeFlow === 'agency'){
      document.getElementById('ha_company').value  = agencyAnswers.company_name || '';
      document.getElementById('ha_psara').value        = agencyAnswers.license_no || '';
      document.getElementById('ha_psara_expiry').value = agencyAnswers.psara_expiry || '';
      document.getElementById('ha_gst').value          = agencyAnswers.gst_no || '';
      document.getElementById('ha_city').value     = agencyAnswers.city || '';
      document.getElementById('ha_state').value    = agencyAnswers.state || '';
      document.getElementById('ha_pincode').value  = agencyAnswers.pincode || '';
      document.getElementById('ha_cities').value   = agencyAnswers.city || '';
      document.getElementById('ha_address').value  = agencyAnswers.address || '';
      document.getElementById('ha_name').value     = agencyAnswers.name || '';
      document.getElementById('ha_phone').value    = agencyAnswers.phone || '';
      document.getElementById('ha_email').value    = agencyAnswers.email || '';
      document.getElementById('ha_password').value = agencyAnswers.password || '';
      document.getElementById('ha_password_confirm').value = agencyAnswers.password || '';

      var svcContainer = document.getElementById('ha_services_container');
      svcContainer.innerHTML = '';
      (agencyAnswers.services || []).forEach(function(s){
        var i = document.createElement('input');
        i.type = 'hidden'; i.name = 'services[]'; i.value = s;
        svcContainer.appendChild(i);
      });
      // E-sign consent
      document.getElementById('ha_terms_accepted').value    = agencyAnswers.terms_accepted ? '1' : '0';
      document.getElementById('ha_digital_signature').value = agencyAnswers.digital_signature || '';

      setTimeout(function(){ document.getElementById('formAgency').submit(); }, 900);
    } else if (activeFlow === 'vendor'){
      // Vendor flow
      document.getElementById('hv_company').value     = agencyAnswers.company_name || '';
      document.getElementById('hv_category').value    = Array.isArray(agencyAnswers.category) ? agencyAnswers.category.join(', ') : (agencyAnswers.category || '');
      document.getElementById('hv_gst').value         = agencyAnswers.gst_no || '';
      document.getElementById('hv_address').value     = agencyAnswers.address || '';
      document.getElementById('hv_city').value        = agencyAnswers.city || '';
      document.getElementById('hv_state').value       = agencyAnswers.state || '';
      document.getElementById('hv_pincode').value     = agencyAnswers.pincode || '';
      document.getElementById('hv_experience').value  = agencyAnswers.experience || '';
      document.getElementById('hv_description').value = agencyAnswers.description || '';
      document.getElementById('hv_name').value        = agencyAnswers.name || '';
      document.getElementById('hv_phone').value       = agencyAnswers.phone || '';
      document.getElementById('hv_email').value       = agencyAnswers.email || '';
      document.getElementById('hv_password').value    = agencyAnswers.password || '';
      document.getElementById('hv_password_confirm').value = agencyAnswers.password || '';

      // E-sign consent
      document.getElementById('hv_terms_accepted').value    = agencyAnswers.terms_accepted ? '1' : '0';
      document.getElementById('hv_digital_signature').value = agencyAnswers.digital_signature || '';
      setTimeout(function(){ document.getElementById('formVendor').submit(); }, 900);
    } else {
      // Client flow
      document.getElementById('hc_company').value  = agencyAnswers.company_name || '';
      document.getElementById('hc_gst').value      = agencyAnswers.gst_no || '';
      document.getElementById('hc_address').value  = agencyAnswers.address || '';
      document.getElementById('hc_name').value     = agencyAnswers.name || '';
      document.getElementById('hc_phone').value    = agencyAnswers.phone || '';
      document.getElementById('hc_email').value    = agencyAnswers.email || '';
      document.getElementById('hc_password').value = agencyAnswers.password || '';
      document.getElementById('hc_password_confirm').value = agencyAnswers.password || '';
      // E-sign consent
      document.getElementById('hc_terms_accepted').value    = agencyAnswers.terms_accepted ? '1' : '0';
      document.getElementById('hc_digital_signature').value = agencyAnswers.digital_signature || '';
      setTimeout(function(){ document.getElementById('formClient').submit(); }, 900);
    }
  }

  function startAgencyChat(){ startTypeform('agency'); }
  function startClientChat(){ startTypeform('client'); }
  function startVendorChat(){ startTypeform('vendor'); }

  function startTypeform(flow){
    activeFlow = flow;
    document.getElementById('progressWrap').style.display = 'none';
    document.getElementById('wizardWrap').style.display = 'none';
    document.getElementById('agencyChat').style.display = 'block';
    var wc = document.getElementById('wizardCard');
    if (wc) wc.classList.remove('is-role-step');

    // Set dynamic form title + tagline based on flow
    var tagEl = document.getElementById('chatFormTag');
    var subEl = document.querySelector('.chat-brand-sub');
    if (tagEl && subEl){
      if (flow === 'vendor'){
        tagEl.textContent = 'Vendor Registration';
        subEl.textContent = 'Your profile will be shown publicly · takes ~2 min';
      } else if (flow === 'agency'){
        tagEl.textContent = 'Agency Registration';
        subEl.textContent = 'PSARA verification in 24 hours · takes ~2 min';
      } else {
        tagEl.textContent = 'Client Registration';
        subEl.textContent = 'Post tenders anonymously · takes ~1 min';
      }
    }

    curQ = 0;
    agencyAnswers = {};
    customServices = [];
    window.__gdCustomByField = {};
    renderQuestion();
  }

  window.restartAgencyChat = function(){
    document.getElementById('agencyChat').style.display = 'none';
    document.getElementById('wizardWrap').style.display = '';
    var pw = document.getElementById('progressWrap');
    if (pw) pw.style.display = 'none';
    document.querySelectorAll('.role-card').forEach(function(c){ c.classList.remove('selected'); });
    role = null;
    agencyAnswers = {};
    curQ = 0;
    document.getElementById('step1').style.display = '';
    var wc = document.getElementById('wizardCard');
    if (wc) wc.classList.add('is-role-step');
  };

  // Back/Previous link
  var chatBackEl = document.getElementById('chatBackLink');
  if (chatBackEl){
    chatBackEl.addEventListener('click', function(){
      if (curQ > 0) goToQuestion(curQ - 1);
    });
  }

  /* ── Init: auto-start typeform if ?tab= ─── */
  if (role === 'agency'){
    document.getElementById('step1').style.display = 'none';
    setTimeout(startAgencyChat, 150);
  } else if (role === 'client'){
    document.getElementById('step1').style.display = 'none';
    setTimeout(startClientChat, 150);
  } else if (role === 'vendor'){
    document.getElementById('step1').style.display = 'none';
    setTimeout(startVendorChat, 150);
  }

})();
</script>

<?php
/* Status stories viewer — needs to be on every page that has .gd-story-btn,
   so the daily-updates icon in the navbar opens the proper modal instead of
   falling back to the inline alert() placeholder. */
require_once __DIR__ . '/includes/status-viewer.php';
?>
</div><!-- /gd-public-shell -->
</body>
</html>

