<?php
declare(strict_types=1);
require_once __DIR__ . '/config/auth.php';

if (isLoggedIn()) { redirectByRole(); }

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign In — GooseDock</title>
  <meta name="description" content="Sign in to GooseDock — India's first security tender platform.">
  <link rel="icon" type="image/png" href="<?= APP_URL ?>/assets/img/favicon-32.png"><link rel="icon" type="image/png" sizes="32x32" href="<?= APP_URL ?>/assets/img/favicon-32.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/responsive.css">
  <script src="<?= APP_URL ?>/assets/js/lucide.min.js"></script>
  <style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
    html,body{height:100%;font-family:'Inter',system-ui,sans-serif;-webkit-font-smoothing:antialiased;background:#FAF9F5}
    h1,h2,h3,h4,h5,h6{font-family:'Plus Jakarta Sans',sans-serif}
    a{text-decoration:none;color:inherit}

    :root{
      --bg-base:   #FAF9F5;
      --bg-deep:   #e4d8bf;
      --bg-dark:   #1a1414;
      --cta:       #2c6a54;
      --cta-hover: #2c6a54;
      --copper:    #c0654a;
      --copper-dk: #c0654a;
      --gold:      #a68a4a;
      --olive:     #4d6530;
      --text:      #1a1414;
      --text2:     rgba(26,20,20,.72);
      --text3:     rgba(26,20,20,.52);
      --err:       #c0654a;
      --ok:        #4d6530;
      --font-head: 'Plus Jakarta Sans', sans-serif;
      --font-body: 'Inter', sans-serif;
    }

    /* Background dot-grid pattern (matches homepage) */
    body::before{content:'';position:fixed;inset:0;background-image:radial-gradient(circle,rgba(26,20,20,.05) 1px,transparent 1px);background-size:40px 40px;z-index:-1;pointer-events:none;opacity:.6}

    /* ── Layout ── */
    .page{min-height:100vh;display:grid;grid-template-columns:1.1fr 1fr;position:relative;max-width:1480px;margin:0 auto;box-shadow:0 40px 80px rgba(0,0,0,.18),0 15px 35px rgba(0,0,0,.1)}

    /* ══════ LEFT BRANDING PANEL — dark editorial ══════ */
    .left-panel{
      background:#2c6a54;position:relative;overflow:hidden;padding:40px 48px;
      display:flex;flex-direction:column;
      border:1px solid rgba(0,0,0,.15);border-right:none;
    }
    /* Diagonal stripe texture */
    .left-panel::before{
      content:'';position:absolute;inset:0;
      background-image:none;
      pointer-events:none;z-index:0;
    }
    /* Decorative corner accent */
    .left-panel::after{
      content:'';position:absolute;top:0;right:0;width:80px;height:80px;
      background:#c0654a;clip-path:polygon(100% 0,100% 100%,0 0);pointer-events:none;z-index:1;
    }

    /* Brand row */
    .left-brand{display:flex;align-items:center;gap:12px;margin-bottom:auto;position:relative;z-index:2;animation:fadeInDown .7s cubic-bezier(.22,1,.36,1) backwards}
    .brand-logo{
      position:relative;
      padding:2px 18px 2px 2px;
      background:linear-gradient(135deg,rgba(250,247,240,.12),rgba(192,101,74,.08));
      border:1px solid rgba(250,247,240,.22);
      border-radius:999px;
      backdrop-filter:blur(10px) saturate(150%);
      -webkit-backdrop-filter:blur(10px) saturate(150%);
      box-shadow:0 8px 24px rgba(0,0,0,.18),inset 0 1px 0 rgba(255,255,255,.2),inset 0 -1px 0 rgba(0,0,0,.15);
      text-decoration:none;
    }
    .brand-logo::before{
      content:'';position:absolute;inset:0;border-radius:inherit;
      background:linear-gradient(135deg,rgba(192,101,74,.12),transparent 50%);
      pointer-events:none;
    }
    .brand-logo:hover{
      background:linear-gradient(135deg,rgba(250,247,240,.18),rgba(192,101,74,.12));
      box-shadow:0 12px 30px rgba(0,0,0,.22),inset 0 1px 0 rgba(255,255,255,.28);
      transform:translateY(-1px);
    }
    .brand-logo-mark{
      display:inline-flex;align-items:center;justify-content:center;
      width:74px;height:74px;border-radius:50%;flex-shrink:0;
      background:linear-gradient(135deg,#FAF9F5,#f0ebe0);
      box-shadow:0 6px 16px rgba(0,0,0,.28),inset 0 1px 0 rgba(255,255,255,.6),inset 0 -1px 0 rgba(0,0,0,.08);
      border:1px solid rgba(0,0,0,.08);
      position:relative;z-index:1;
      padding:0;
    }
    .brand-logo-text{
      display:inline-flex;flex-direction:column;align-items:center;justify-content:center;gap:0;
      font-family:var(--font-head);font-size:1.25rem;font-weight:900;
      letter-spacing:.14em;text-transform:uppercase;line-height:1;
      color:#FAF9F5;
      position:relative;z-index:1;
      text-align:center;
    }
    .brand-logo-text > em{font-style:normal;display:inline-block;line-height:1}
    .brand-logo-text .fill{color:#FAF9F5}
    .brand-logo-text .stroke{
      color:#c0654a;
      -webkit-text-stroke:0;
      text-stroke:0;
      text-shadow:0 1px 2px rgba(192,101,74,.35);
    }
    .brand-logo-text .rule{
      display:none;
    }
    .brand-badge{
      display:inline-flex;align-items:center;gap:5px;
      font-size:0.62rem;font-weight:800;padding:3px 10px;
      background:rgba(77,101,48,.2);color:#a8c49a;border:1px solid rgba(77,101,48,.4);
      letter-spacing:1.2px;text-transform:uppercase;
      box-shadow:0 3px 8px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.1);
    }
    .brand-badge::before{content:'';width:5px;height:5px;background:#a8c49a;border-radius:50%;animation:blink 1.5s infinite;box-shadow:0 0 8px rgba(139,196,163,.7)}
    @keyframes blink{0%,100%{opacity:1}50%{opacity:.4}}

    .left-content{flex:1;display:flex;flex-direction:column;justify-content:center;position:relative;z-index:2;padding:24px 0}

    /* Eyebrow award badge — GLOSSY POLISHED GOLD (matches homepage hero) */
    .left-eyebrow{
      display:inline-flex;align-items:center;gap:12px;
      color:#2D1F02;font-size:0.7rem;font-weight:800;
      text-transform:uppercase;letter-spacing:2.8px;
      width:fit-content;padding:9px 20px 9px 14px;
      background:linear-gradient(180deg,#FFE89A 0%,#E8C763 18%,#C8A442 50%,#A88528 80%,#C8A442 100%);
      border:1.5px solid #8E7220;
      margin-bottom:22px;position:relative;overflow:hidden;
      box-shadow:
        0 0 0 1px rgba(255,232,154,.5),
        0 0 18px rgba(232,199,99,.6),
        0 0 36px rgba(200,164,66,.35),
        0 6px 16px rgba(142,114,32,.45),
        0 2px 4px rgba(0,0,0,.12),
        inset 0 1.5px 0 rgba(255,250,234,.85),
        inset 0 -1.5px 0 rgba(80,55,10,.35);
      text-shadow:0 1px 0 rgba(255,250,234,.7),0 -1px 0 rgba(80,55,10,.35);
      animation:fadeInDown .8s cubic-bezier(.22,1,.36,1) .1s backwards;
      transition:transform .25s cubic-bezier(.4,0,.2,1),box-shadow .25s,border-color .25s;
    }
    .left-eyebrow::before{
      content:'';position:absolute;top:0;bottom:0;left:-40%;width:35%;
      background:linear-gradient(90deg,transparent 0%,rgba(255,255,255,.55) 45%,rgba(255,255,255,.85) 50%,rgba(255,255,255,.55) 55%,transparent 100%);
      transform:skewX(-22deg);
      animation:eyebrowGoldShine 4s ease-in-out infinite;
      pointer-events:none;z-index:0;
    }
    .left-eyebrow::after{
      content:'';position:absolute;top:1px;left:6px;right:6px;height:45%;
      background:linear-gradient(180deg,rgba(255,255,255,.55) 0%,rgba(255,255,255,.18) 60%,transparent 100%);
      pointer-events:none;z-index:0;
    }
    @keyframes eyebrowGoldShine{0%,50%{left:-40%}85%,100%{left:130%}}
    .left-eyebrow svg{
      width:15px;height:15px;color:#4A3608;
      filter:drop-shadow(0 1px 0 rgba(255,250,234,.7)) drop-shadow(0 -1px 0 rgba(80,55,10,.35));
      position:relative;z-index:2;
    }
    .left-eyebrow > *{position:relative;z-index:2}
    .left-eyebrow:hover{
      border-color:#B89234;
      transform:translateY(-2px) scale(1.03);
      box-shadow:
        0 0 0 2px rgba(255,232,154,.55),
        0 0 26px rgba(232,199,99,.75),
        0 0 52px rgba(200,164,66,.45),
        0 12px 26px rgba(142,114,32,.5),
        0 4px 8px rgba(0,0,0,.14),
        inset 0 1.5px 0 rgba(255,250,234,.95),
        inset 0 -1.5px 0 rgba(80,55,10,.4);
    }

    /* Headline with 3D letterpress */
    .left-h{
      font-family:var(--font-head);
      font-size:clamp(2rem,3vw,3rem);font-weight:800;
      color:#FAF9F5;line-height:1.02;letter-spacing:-1.4px;
      margin-bottom:18px;text-shadow:0 2px 20px rgba(0,0,0,.1);
      animation:fadeInDown .9s cubic-bezier(.22,1,.36,1) .2s backwards;
    }
    .left-h em{
      font-style:normal;color:#FAF9F5;font-weight:900;letter-spacing:-1.5px;
      display:inline-block;background:#c0654a;padding:2px 14px 4px;margin-top:4px;
      transform:rotate(-.8deg);
      box-shadow:0 10px 24px rgba(192,101,74,.4),0 3px 8px rgba(0,0,0,.07),inset 0 1px 0 rgba(255,255,255,.25),inset 0 -2px 0 rgba(0,0,0,.08);
      animation:stampIn 1s cubic-bezier(.34,1.4,.64,1) .5s backwards;
    }
    @keyframes stampIn{0%{opacity:0;transform:rotate(4deg) scale(.85)}100%{opacity:1;transform:rotate(-.8deg) scale(1)}}

    .left-sub{
      font-size:1rem;color:rgba(239,229,208,.7);line-height:1.65;
      max-width:440px;margin-bottom:28px;padding-left:14px;
      border-left:3px solid #c0654a;
      animation:fadeInDown 1s cubic-bezier(.22,1,.36,1) .3s backwards;
    }

    /* Feature cards — glass 3D on dark */
    .features{display:flex;flex-direction:column;gap:10px;margin-bottom:24px}
    .feat{
      display:flex;align-items:flex-start;gap:14px;
      padding:14px 16px;background:rgba(239,229,208,.05);
      border:1px solid rgba(239,229,208,.1);border-left:3px solid transparent;
      transition:all .3s cubic-bezier(.4,0,.2,1);position:relative;overflow:hidden;
      animation:fadeInLeft .6s cubic-bezier(.22,1,.36,1) backwards;
    }
    .feat:nth-child(1){animation-delay:.4s}
    .feat:nth-child(2){animation-delay:.5s}
    .feat:nth-child(3){animation-delay:.6s}
    .feat:nth-child(4){animation-delay:.7s}
    .feat:hover{background:rgba(239,229,208,.08);border-left-color:#c0654a;transform:translateX(4px);box-shadow:0 10px 24px rgba(192,101,74,.15)}
    .feat-icn{
      width:38px;height:38px;flex-shrink:0;
      display:flex;align-items:center;justify-content:center;color:#FAF9F5;
      box-shadow:0 8px 16px rgba(0,0,0,.12),0 2px 4px rgba(0,0,0,.07),inset 0 1px 0 rgba(255,255,255,.25),inset 0 -2px 0 rgba(0,0,0,.08);
      transform:perspective(200px) rotateX(8deg) rotateY(-8deg);transition:transform .3s;
    }
    .feat:hover .feat-icn{transform:perspective(200px) rotateX(0) rotateY(0) scale(1.08)}
    .feat-icn svg{width:18px;height:18px;filter:drop-shadow(0 1px 2px rgba(0,0,0,.1))}
    .feat-icn.a{background:#2c6a54}
    .feat-icn.b{background:#c0654a}
    .feat-icn.c{background:#4d6530}
    .feat-icn.d{background:#a68a4a}
    .feat-txt h4{font-family:var(--font-head);font-size:0.9rem;font-weight:800;color:#FAF9F5;margin-bottom:3px;letter-spacing:-.1px}
    .feat-txt p{font-size:0.78rem;color:rgba(239,229,208,.55);line-height:1.55}

    /* Stats row */
    .left-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;animation:fadeInDown 1s cubic-bezier(.22,1,.36,1) .8s backwards}
    .lst{
      background:rgba(239,229,208,.05);border:1px solid rgba(239,229,208,.1);
      padding:14px 10px;text-align:center;position:relative;overflow:hidden;
      transition:all .3s;
    }
    .lst:hover{background:rgba(239,229,208,.08);border-color:rgba(192,101,74,.4);transform:translateY(-2px)}
    .lst::before{content:'';position:absolute;top:0;left:0;right:0;height:2px;background:#c0654a}
    .lst-num{font-family:var(--font-head);font-size:1.3rem;font-weight:900;color:#c0654a;line-height:1;margin-bottom:4px;letter-spacing:-.5px;text-shadow:0 2px 8px rgba(192,101,74,.3)}
    .lst-lbl{font-size:0.62rem;color:rgba(239,229,208,.55);text-transform:uppercase;letter-spacing:1.4px;font-weight:700}

    .left-footer{
      margin-top:28px;font-size:0.72rem;color:rgba(239,229,208,.38);
      position:relative;z-index:2;display:flex;align-items:center;gap:8px;flex-wrap:wrap;
      animation:fadeInDown 1s cubic-bezier(.22,1,.36,1) .9s backwards;
    }
    .left-footer a{color:rgba(239,229,208,.55);transition:color .2s}
    .left-footer a:hover{color:#c0654a}
    .left-footer-sep{color:rgba(239,229,208,.25)}

    /* ══════ RIGHT FORM PANEL — cream glass ══════ */
    .right-panel{
      background:rgba(255,250,240,.6);backdrop-filter:blur(24px) saturate(160%);-webkit-backdrop-filter:blur(24px) saturate(160%);
      border:1px solid rgba(0,0,0,.12);border-left:2px solid #c0654a;
      display:flex;flex-direction:column;align-items:center;justify-content:center;
      padding:48px 40px;position:relative;overflow:hidden;
    }
    /* Decorative corner accent */
    .right-panel::before{
      content:'';position:absolute;top:0;left:0;width:80px;height:80px;
      background:#c0654a;clip-path:polygon(0 0,100% 0,0 100%);pointer-events:none;opacity:.15;
    }
    .form-wrap{width:100%;max-width:420px;position:relative;z-index:2;animation:fadeInRight .7s cubic-bezier(.22,1,.36,1) backwards}

    /* Form heading */
    .form-head{margin-bottom:30px;text-align:center}
    .form-kicker{
      display:inline-flex;align-items:center;gap:7px;
      font-size:0.62rem;font-weight:800;letter-spacing:2.8px;text-transform:uppercase;
      color:#c0654a;margin-bottom:14px;
    }
    .form-kicker-bar{width:24px;height:2px;background:#c0654a;box-shadow:0 2px 6px rgba(192,101,74,.4)}
    .form-head h2{
      font-family:var(--font-head);font-size:2rem;font-weight:800;
      color:var(--text);letter-spacing:-1.2px;margin-bottom:8px;line-height:1.1;
    }
    .form-head h2 em{font-style:normal;color:#c0654a;font-weight:900}
    .form-head p{font-size:0.92rem;color:var(--text2)}

    /* Flash */
    .flash{
      display:flex;align-items:flex-start;gap:10px;
      padding:12px 14px;border-radius:0;
      font-size:0.85rem;font-weight:500;margin-bottom:20px;border:1px solid;border-left-width:3px;
      animation:fadeInDown .5s ease backwards;
    }
    .flash.ok{background:rgba(77,101,48,.1);color:#4d6530;border-color:rgba(77,101,48,.3);border-left-color:#4d6530}
    .flash.err{background:rgba(192,101,74,.1);color:#c0654a;border-color:rgba(192,101,74,.3);border-left-color:#c0654a}
    .flash.info{background:rgba(44,106,84,.08);color:#2c6a54;border-color:rgba(44,106,84,.25);border-left-color:#2c6a54}
    .flash.warning{background:rgba(192,101,74,.1);color:#c0654a;border-color:rgba(192,101,74,.3);border-left-color:#c0654a}

    /* Fields */
    .field{margin-bottom:16px}
    .field-top{display:flex;align-items:center;justify-content:space-between;margin-bottom:7px}
    .f-label{font-family:var(--font-body);font-size:0.74rem;font-weight:700;color:var(--text);letter-spacing:.5px;text-transform:uppercase}
    .f-label .req{color:#c0654a;margin-left:2px}
    .f-link{font-size:0.78rem;font-weight:600;color:var(--copper);transition:all .2s}
    .f-link:hover{color:#2c6a54;text-decoration:underline;text-underline-offset:2px}
    .inp-wrap{position:relative}
    .inp-ico{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:rgba(26,20,20,.35);pointer-events:none;width:16px;height:16px;transition:color .25s}
    .inp-eye{position:absolute;right:12px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:rgba(26,20,20,.4);padding:6px;display:flex;align-items:center;transition:color .2s}
    .inp-eye:hover{color:#c0654a}
    .f-input{
      width:100%;height:48px;padding:0 42px;
      background:rgba(255,250,240,.8);border:1px solid rgba(0,0,0,.15);
      font-family:var(--font-body);font-size:0.92rem;font-weight:500;
      color:var(--text);outline:none;
      transition:all .25s cubic-bezier(.4,0,.2,1);
      box-shadow:inset 0 2px 4px rgba(0,0,0,.05),inset 0 1px 0 rgba(255,255,255,.6);
    }
    .f-input::placeholder{color:rgba(26,20,20,.35);font-weight:400}
    .f-input:hover{border-color:rgba(0,0,0,.08);background:rgba(255,250,240,.95)}
    .f-input:focus{
      border-color:#c0654a;background:#fff;
      box-shadow:0 0 0 3px rgba(192,101,74,.15),inset 0 2px 4px rgba(0,0,0,.03),inset 0 1px 0 rgba(255,255,255,.7);
    }
    .f-input:focus + .inp-ico,.inp-wrap:focus-within .inp-ico{color:#c0654a}
    .f-input.has-err{border-color:#c0654a;box-shadow:0 0 0 3px rgba(192,101,74,.12);animation:shake .4s}
    @keyframes shake{0%,100%{transform:translateX(0)}25%{transform:translateX(-4px)}75%{transform:translateX(4px)}}

    /* Remember row */
    .rem-row{display:flex;align-items:center;gap:9px;margin-bottom:22px}
    .rem-row input{width:16px;height:16px;accent-color:#2c6a54;cursor:pointer}
    .rem-row label{font-size:0.82rem;color:var(--text2);cursor:pointer;font-weight:500}

    /* Submit button — 3D burgundy */
    .btn-submit{
      width:100%;height:50px;color:#FAF9F5;
      background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);
      border:1px solid #2c6a54;border-radius:10px;
      font-family:var(--font-body);font-size:0.92rem;font-weight:700;letter-spacing:.5px;text-transform:uppercase;
      cursor:pointer;display:flex;align-items:center;justify-content:center;gap:9px;
      transition:all .25s cubic-bezier(.4,0,.2,1);position:relative;overflow:hidden;
      box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15);
      text-shadow:0 1px 2px rgba(0,0,0,.35);
    }
    .btn-submit::before{
      content:'';position:absolute;top:0;left:-100%;width:80%;height:100%;
      background:rgba(255,255,255,.15);transform:skewX(-20deg);transition:left .5s;
      pointer-events:none;
    }
    .btn-submit:hover{color:#FAF9F5;transform:translateY(-1px);box-shadow:0 10px 20px rgba(44,106,84,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18)}
    .btn-submit:hover::before{left:130%}
    .btn-submit:active{transform:translateY(0)}
    .btn-submit:disabled{opacity:.6;cursor:not-allowed;transform:none}
    .btn-submit svg{width:17px;height:17px;transition:transform .25s;filter:drop-shadow(0 1px 2px rgba(0,0,0,.1))}
    .btn-submit:hover svg:last-child{transform:translateX(4px)}

    /* Divider */
    .divider{display:flex;align-items:center;gap:12px;font-size:0.72rem;font-weight:700;color:var(--text3);margin:20px 0;text-transform:uppercase;letter-spacing:2px}
    .divider::before,.divider::after{content:'';flex:1;height:1px;background:rgba(0,0,0,.12)}

    /* Create account secondary button */
    .btn-create{
      width:100%;height:46px;background:rgba(255,250,240,.5);color:var(--text);
      border:1px solid rgba(192,101,74,.4);font-family:var(--font-body);
      font-size:0.86rem;font-weight:700;letter-spacing:.4px;text-transform:uppercase;
      cursor:pointer;display:flex;align-items:center;justify-content:center;gap:8px;
      transition:all .25s cubic-bezier(.4,0,.2,1);
      box-shadow:0 6px 14px rgba(192,101,74,.1),inset 0 1px 0 rgba(255,255,255,.6);
    }
    @media (hover: hover) {
      .btn-create:hover{background:#c0654a;color:#fff;border-color:#c0654a;transform:translateY(-2px);box-shadow:0 12px 24px rgba(192,101,74,.35),inset 0 1px 0 rgba(255,255,255,.2)}
      .btn-create:hover svg{transform:scale(1.1)}
    }
    .btn-create svg{width:16px;height:16px;transition:transform .25s}

    /* Trust badges */
    .trust{display:flex;align-items:center;justify-content:center;gap:6px;margin-top:24px;padding-top:20px;border-top:1px solid rgba(0,0,0,.1);flex-wrap:wrap}
    .t-badge{
      display:inline-flex;align-items:center;gap:5px;
      font-size:0.68rem;font-weight:700;color:var(--text2);
      padding:5px 10px;background:rgba(255,250,240,.5);border:1px solid rgba(0,0,0,.08);
      letter-spacing:.3px;transition:all .22s;
    }
    .t-badge:hover{border-color:#c0654a;color:#c0654a;transform:translateY(-1px)}
    .t-badge svg{width:12px;height:12px}
    .t-badge.ok svg{color:#4d6530}
    .t-badge.a svg{color:#c0654a}
    .t-badge.b svg{color:#2c6a54}

    /* Form footer */
    .form-foot{margin-top:22px;text-align:center;font-size:0.8rem;color:var(--text3);font-weight:500}
    .form-foot-q{display:block;margin-bottom:10px}
    .reg-links{display:flex;justify-content:center;gap:8px;flex-wrap:wrap}
    .reg-links a{
      flex:1 1 0;min-width:84px;max-width:130px;
      padding:8px 6px;border:1px solid rgba(192,101,74,.28);border-radius:9px;
      background:rgba(192,101,74,.06);color:#c0654a;font-weight:700;font-size:.82rem;
      text-align:center;transition:all .18s ease}
    .reg-links a:hover{background:#c0654a;border-color:#c0654a;color:#fff;transform:translateY(-1px)}

    /* Animations */
    @keyframes fadeInDown{from{opacity:0;transform:translateY(-20px)}to{opacity:1;transform:translateY(0)}}
    @keyframes fadeInLeft{from{opacity:0;transform:translateX(-20px)}to{opacity:1;transform:translateX(0)}}
    @keyframes fadeInRight{from{opacity:0;transform:translateX(20px)}to{opacity:1;transform:translateX(0)}}
    @keyframes spin{to{transform:rotate(360deg)}}
    .spin{animation:spin .85s linear infinite}

    /* Responsive — Editorial brand-aligned mobile design */
    @media(max-width:960px){
      .page{grid-template-columns:1fr;max-width:100%;box-shadow:none;background:transparent;min-height:auto;align-items:flex-start}
      .left-panel{display:none}
      .right-panel{
        background:transparent !important;
        min-height:auto !important;
        padding:24px 16px 16px !important;
        border:none !important;
        display:block !important;
      }
      .right-panel::before{display:none}

      /* Wrap form in an editorial card matching other pages */
      .form-wrap{
        background:#fff !important;
        border:1px solid rgba(44,106,84,.12) !important;
        border-left:3px solid #c0654a !important;
        padding:30px 22px !important;
        box-shadow:0 12px 30px rgba(44,106,84,.06), 0 4px 10px rgba(44,106,84,.04) !important;
        max-width:480px !important;
        margin:0 auto !important;
        position:relative;
        width:100% !important;
      }

      .form-head{margin-bottom:24px !important;text-align:center}
      .form-kicker{
        display:inline-flex !important;align-items:center;gap:10px;
        font-family:'Plus Jakarta Sans',sans-serif !important;
        font-size:.62rem !important;font-weight:800 !important;
        letter-spacing:2.2px !important;text-transform:uppercase !important;
        color:#c0654a !important;
        margin-bottom:14px !important;
        padding:0 !important;background:transparent !important;border:none !important;
      }
      .form-kicker-bar{
        width:24px !important;height:1.5px !important;
        background:#c0654a !important;display:inline-block !important;
      }
      .form-head h2{
        font-family:'Plus Jakarta Sans',sans-serif !important;
        font-size:1.85rem !important;
        font-weight:900 !important;
        color:#2c6a54 !important;
        line-height:1.1 !important;
        letter-spacing:-.6px !important;
        margin-bottom:10px !important;
      }
      .form-head h2 em, .form-head h2 .accent{
        color:#c0654a !important;
        font-style:normal !important;
      }
      .form-head p{
        color:rgba(26,20,20,.6) !important;
        font-size:.86rem !important;
        line-height:1.5 !important;
      }

      /* Form labels — editorial uppercase */
      .f-label{
        font-family:'Plus Jakarta Sans',sans-serif !important;
        font-size:.66rem !important;
        font-weight:800 !important;
        letter-spacing:1.2px !important;
        text-transform:uppercase !important;
        color:rgba(26,20,20,.65) !important;
      }

      /* Input fields — coral bottom underline like brand wizards */
      .f-input{
        height:50px !important;
        background:rgba(255,250,240,.7) !important;
        border:1px solid rgba(0,0,0,.1) !important;
        border-bottom:2px solid #c0654a !important;
        font-size:1rem !important;
        font-weight:500;
        border-radius:0 !important;
      }
      .f-input:focus{
        border-color:#c0654a !important;
        border-bottom-color:#2c6a54 !important;
        background:#fff !important;
        box-shadow:0 0 0 3px rgba(192,101,74,.15) !important;
      }

      .inp-wrap .inp-ico{color:#c0654a !important}

      /* "Forgot password?" link — coral */
      .f-link, a.f-link{font-size:.74rem !important;font-weight:700 !important;color:#c0654a !important}

      /* Submit button — solid emerald with brand styling */
      .btn-submit, button.btn-submit{
        height:52px !important;
        color:#FAF9F5 !important;
        background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%) !important;
        font-family:'Plus Jakarta Sans',sans-serif !important;
        font-size:.82rem !important;
        font-weight:900 !important;
        letter-spacing:1.5px !important;
        text-transform:uppercase !important;
        border:1px solid #2c6a54 !important;
        border-radius:10px !important;
        box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15) !important;
        text-shadow:0 1px 2px rgba(0,0,0,.35) !important;
        margin-top:6px !important;
        width:100% !important;
      }
      @media (hover: hover) {
        .btn-submit:hover{color:#FAF9F5 !important;box-shadow:0 10px 20px rgba(44,106,84,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18) !important}
      }

      /* OR divider — editorial typography */
      .divider{
        font-family:'Plus Jakarta Sans',sans-serif !important;
        font-size:.66rem !important;font-weight:800 !important;
        letter-spacing:2px !important;text-transform:uppercase !important;
        color:rgba(26,20,20,.4) !important;
        margin:20px 0 16px !important;
      }

      /* Create new account button — outlined coral */
      .btn-create, a.btn-create{
        display:flex !important;align-items:center !important;justify-content:center !important;gap:8px !important;
        height:48px !important;
        background:rgba(192,101,74,.06) !important;
        border:1.5px solid #c0654a !important;
        color:#c0654a !important;
        font-family:'Plus Jakarta Sans',sans-serif !important;
        font-size:.78rem !important;font-weight:800 !important;
        letter-spacing:1.2px !important;text-transform:uppercase !important;
        border-radius:0 !important;
        text-decoration:none !important;
        width:100% !important;
      }
      @media (hover: hover) {
        .btn-create:hover{background:#c0654a !important;color:#fff !important}
      }

      /* Trust badges row — capsule pills */
      .trust{
        display:flex !important;flex-wrap:wrap !important;gap:6px !important;
        justify-content:center !important;margin:20px 0 0 !important;
      }
      .t-badge, .t-badge.a, .t-badge.b, .t-badge.ok{
        display:inline-flex !important;align-items:center;gap:5px;
        padding:5px 11px !important;
        background:rgba(44,106,84,.06) !important;
        border:1px solid rgba(44,106,84,.2) !important;
        color:#2c6a54 !important;
        font-family:'Plus Jakarta Sans',sans-serif !important;
        font-size:.62rem !important;font-weight:800 !important;
        letter-spacing:.5px !important;text-transform:uppercase !important;
        border-radius:999px !important;
      }
      .t-badge.b{
        background:rgba(192,101,74,.08) !important;
        border-color:rgba(192,101,74,.3) !important;
        color:#c0654a !important;
      }

      /* Footer link "Don't have an account?" */
      .form-foot{
        text-align:center !important;font-size:.82rem !important;
        color:rgba(26,20,20,.6) !important;
        margin-top:20px !important;
        line-height:1.6 !important;
      }
      .reg-links a{
        font-weight:800 !important;text-decoration:none !important;
      }

      /* Remember-me row — single line, no wrap */
      .rem-row{
        display:flex !important;align-items:center !important;gap:8px !important;
        margin:12px 0 18px !important;
        flex-direction:row !important;
        flex-wrap:nowrap !important;
        justify-content:flex-start !important;
        width:100% !important;
      }
      .rem-row input[type="checkbox"]{
        width:18px !important;height:18px !important;
        accent-color:#2c6a54;cursor:pointer;
        flex-shrink:0 !important;margin:0 !important;
      }
      .rem-row label{
        font-size:.82rem !important;
        color:rgba(26,20,20,.7) !important;
        white-space:nowrap !important;
        cursor:pointer;
        line-height:1.2 !important;
        font-weight:500;
        flex:0 0 auto !important;
      }

      /* Field row — label+link aligned */
      .field-top{margin-bottom:6px !important}
    }
    @media(max-width:480px){
      .right-panel{padding:18px 12px 14px !important}
      .form-wrap{padding:26px 18px !important}
      .form-head h2{font-size:1.55rem !important}
      .f-input{height:48px !important;font-size:.95rem !important}
      .btn-submit{height:48px !important;font-size:.78rem !important;letter-spacing:1.2px !important}
      .t-badge{font-size:.6rem !important;padding:4px 9px !important}
      /* Smaller phones — keep on 1 line by shrinking text */
      .rem-row label{font-size:.78rem !important}
    }
    @media(max-width:360px){
      .rem-row label{font-size:.74rem !important}
    }
  </style>
</head>
<body>
<?php require __DIR__ . '/includes/preloader.php'; ?>

<?php require __DIR__ . '/includes/auth-mobile-header.php'; ?>

<div class="page">

  <!-- ── LEFT BRANDING PANEL ── -->
  <div class="left-panel">
    <div class="left-brand">
      <a href="<?= APP_URL ?>/index.php" class="brand-logo" style="cursor:pointer;transition:all .25s;display:inline-flex;align-items:center;gap:12px" onmouseover="this.style.opacity='.9'" onmouseout="this.style.opacity='1'">
        <span class="brand-logo-mark">
          <img src="<?= APP_URL ?>/assets/img/logo.png" alt="" style="height:94px;width:94px;display:block;object-fit:contain;filter:drop-shadow(0 4px 10px rgba(0,0,0,.35))">
        </span>
        <span class="brand-logo-text">
          <em><span class="fill">Goose</span><span class="stroke">Dock</span></em>
          <span class="rule"></span>
        </span>
      </a>
    </div>

    <div class="left-content">
      <div class="left-eyebrow">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/></svg>
        India's First Tender Platform
      </div>
      <h1 class="left-h">
        Where Security<br>
        Agencies Win<br>
        <em>Real Contracts</em>
      </h1>
      <p class="left-sub">
        500+ PSARA-verified agencies bid on live tenders daily. Post your requirement or browse active tenders — completely anonymous.
      </p>

      <div class="features">
        <div class="feat">
          <div class="feat-icn a">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
          </div>
          <div class="feat-txt">
            <h4>100% Anonymous Bidding</h4>
            <p>Client and agency identities hidden until deal confirmation.</p>
          </div>
        </div>
        <div class="feat">
          <div class="feat-icn b">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
          </div>
          <div class="feat-txt">
            <h4>PSARA-Verified Agencies Only</h4>
            <p>Every agency on GooseDock holds a valid PSARA license.</p>
          </div>
        </div>
        <div class="feat">
          <div class="feat-icn c">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 3 14h7l-1 8 10-12h-7l1-8z"/></svg>
          </div>
          <div class="feat-txt">
            <h4>Bids Within 24–48 Hours</h4>
            <p>Post a tender and start receiving competitive bids same day.</p>
          </div>
        </div>
        <div class="feat">
          <div class="feat-icn d">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/></svg>
          </div>
          <div class="feat-txt">
            <h4>Transparent Commission Model</h4>
            <p>Only 1–2% flat commission. No hidden fees, no middlemen.</p>
          </div>
        </div>
      </div>

    </div>

    <div class="left-footer">
      © <?= date('Y') ?> GooseDock Technologies
      <span class="left-footer-sep">·</span>
      <a href="<?= APP_URL ?>/privacy.php" target="_blank" rel="noopener">Privacy</a>
      <span class="left-footer-sep">·</span>
      <a href="<?= APP_URL ?>/terms.php" target="_blank" rel="noopener">Terms</a>
      <span class="left-footer-sep">·</span>
      <a href="<?= APP_URL ?>/refund.php" target="_blank" rel="noopener">Refund</a>
      <span class="left-footer-sep">·</span>
      🇮🇳 Made in India
    </div>
  </div>

  <!-- ── RIGHT FORM PANEL ── -->
  <div class="right-panel">
    <div class="form-wrap">

      <div class="form-head">
        <div class="form-kicker">
          <span class="form-kicker-bar"></span>
          Secure Sign In
          <span class="form-kicker-bar"></span>
        </div>
        <h2>Welcome <em>back</em></h2>
        <p>Sign in to continue to your GooseDock account.</p>
      </div>

      <!-- Flash message -->
      <?php if ($flash): ?>
      <?php
        $ftype = match($flash['type']) {
          'success' => 'ok',
          'danger'  => 'err',
          'warning' => 'warning',
          default   => 'info',
        };
      ?>
      <div class="flash <?= $ftype ?>">
        <i data-lucide="<?= $flash['type'] === 'success' ? 'check-circle-2' : 'alert-circle' ?>" style="width:15px;height:15px;flex-shrink:0;margin-top:1px;"></i>
        <?= e($flash['message']) ?>
      </div>
      <?php endif; ?>

      <!-- Login form -->
      <form method="POST" action="<?= APP_URL ?>/api/auth.php" novalidate id="loginForm">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="login">
        <?php $loginRedirect = $_GET['redirect'] ?? ''; if ($loginRedirect && preg_match('#^/[A-Za-z0-9_/.\-?=&%]*$#', $loginRedirect)): ?>
        <input type="hidden" name="redirect" value="<?= htmlspecialchars($loginRedirect, ENT_QUOTES) ?>">
        <?php endif; ?>

        <!-- Email -->
        <div class="field">
          <div class="field-top">
            <label class="f-label" for="email">Email Address <span class="req">*</span></label>
          </div>
          <div class="inp-wrap">
            <input type="email" id="email" name="email" class="f-input"
                   placeholder="you@company.com"
                   value="<?= e($_GET['email'] ?? '') ?>"
                   autocomplete="email" autofocus required>
            <i data-lucide="mail" class="inp-ico"></i>
          </div>
        </div>

        <!-- Password -->
        <div class="field">
          <div class="field-top">
            <label class="f-label" for="password">Password <span class="req">*</span></label>
            <a href="<?= APP_URL ?>/forgot_password.php" class="f-link">Forgot password?</a>
          </div>
          <div class="inp-wrap">
            <input type="password" id="password" name="password" class="f-input"
                   placeholder="Your secure password"
                   autocomplete="current-password" required>
            <i data-lucide="lock" class="inp-ico"></i>
            <button type="button" id="pwToggle" class="inp-eye" aria-label="Toggle password">
              <i data-lucide="eye" id="pwIcon" style="width:16px;height:16px;"></i>
            </button>
          </div>
        </div>

        <!-- Remember me -->
        <div class="rem-row">
          <input type="checkbox" id="remember" name="remember" value="1">
          <label for="remember">Keep me signed in for 30 days</label>
        </div>

        <!-- Submit -->
        <button type="submit" class="btn-submit" id="loginBtn">
          <i data-lucide="log-in"></i>
          Sign In
          <i data-lucide="arrow-right"></i>
        </button>
      </form>

      <div class="divider">Or</div>

      <a href="<?= APP_URL ?>/register.php" class="btn-create">
        <i data-lucide="user-plus"></i>
        Create a New Account
      </a>

      <!-- Trust badges -->
      <div class="trust">
        <span class="t-badge ok">
          <i data-lucide="shield-check"></i>
          SSL Secured
        </span>
      </div>

      <div class="form-foot">
        <span class="form-foot-q">Don't have an account? Register as</span>
        <div class="reg-links">
          <a href="<?= APP_URL ?>/register.php?tab=vendor">Vendor</a>
          <a href="<?= APP_URL ?>/register.php?tab=agency">Agency</a>
          <a href="<?= APP_URL ?>/register.php?tab=client">Client</a>
        </div>
      </div>

    </div>
  </div>

</div>

<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<script>
window.GD_LOGIN_LOCKED_UNTIL = <?= json_encode($_GET['locked_until'] ?? '') ?>;
window.GD_LOGIN_LOCKED_EMAIL = <?= json_encode($_GET['email'] ?? '') ?>;
(function(){
  lucide.createIcons();

  function formatTimer(seconds) {
    var mins = Math.floor(seconds / 60);
    var secs = seconds % 60;
    return (mins < 10 ? '0' + mins : mins) + ':' + (secs < 10 ? '0' + secs : secs);
  }

  function showLockMessage(timeText) {
    var flash = document.querySelector('.flash');
    if (!flash) {
      var formWrap = document.querySelector('.form-wrap');
      if (formWrap) {
        flash = document.createElement('div');
        flash.className = 'flash err';
        flash.innerHTML = '<i data-lucide="alert-circle" style="width:15px;height:15px;flex-shrink:0;margin-top:1px;"></i> <span id="loginLockMessage">Too many failed attempts. Try again in <strong id="loginLockTimer">' + timeText + '</strong></span>';
        formWrap.insertBefore(flash, formWrap.querySelector('form'));
        lucide.createIcons();
      }
    } else {
      var msg = document.getElementById('loginLockMessage');
      if (msg) {
        msg.innerHTML = 'Too many failed attempts. Try again in <strong id="loginLockTimer">' + timeText + '</strong>';
      } else {
        flash.innerHTML = '<i data-lucide="alert-circle" style="width:15px;height:15px;flex-shrink:0;margin-top:1px;"></i> <span id="loginLockMessage">Too many failed attempts. Try again in <strong id="loginLockTimer">' + timeText + '</strong></span>';
        lucide.createIcons();
      }
    }
  }

  function setLoginLockState(enabled) {
    if (!loginBtn) return;
    if (enabled) {
      loginBtn.disabled = true;
      loginBtn.setAttribute('aria-disabled', 'true');
      loginBtn.dataset.locked = '1';
    } else {
      loginBtn.disabled = false;
      loginBtn.removeAttribute('aria-disabled');
      delete loginBtn.dataset.locked;
    }
  }

  function updateLoginLock() {
    if (!window.GD_LOGIN_LOCKED_UNTIL || !window.GD_LOGIN_LOCKED_EMAIL) {
      return;
    }
    var emailInput = document.getElementById('email');
    if (!emailInput) return;
    if (emailInput.value.trim().toLowerCase() !== window.GD_LOGIN_LOCKED_EMAIL.toLowerCase()) {
      setLoginLockState(false);
      return;
    }

    var target = new Date(window.GD_LOGIN_LOCKED_UNTIL);
    var now = new Date();
    var remaining = Math.max(0, Math.ceil((target - now) / 1000));
    if (remaining <= 0) {
      setLoginLockState(false);
      showLockMessage('00:00');
      return;
    }

    setLoginLockState(true);
    showLockMessage(formatTimer(remaining));
    return remaining;
  }

  // Password toggle
  var toggle  = document.getElementById('pwToggle');
  var pwInput = document.getElementById('password');
  var pwIcon  = document.getElementById('pwIcon');
  if (toggle && pwInput) {
    toggle.addEventListener('click', function(){
      var show = pwInput.type === 'password';
      pwInput.type = show ? 'text' : 'password';
      pwIcon.setAttribute('data-lucide', show ? 'eye-off' : 'eye');
      lucide.createIcons();
    });
  }

  // Form submit — validation + loading state
  var form     = document.getElementById('loginForm');
  var loginBtn = document.getElementById('loginBtn');
  if (form && loginBtn) {
    form.addEventListener('submit', function(e){
      if (loginBtn.dataset.locked === '1') {
        e.preventDefault();
        return;
      }
      var email = document.getElementById('email');
      var pass  = document.getElementById('password');
      [email, pass].forEach(function(f){ f.classList.remove('has-err'); });
      var ok = true;
      if (!email.value.trim()){ email.classList.add('has-err'); ok = false; }
      if (!pass.value.trim()) { pass.classList.add('has-err');  ok = false; }
      if (!ok){ e.preventDefault(); return; }
      loginBtn.disabled = true;
      loginBtn.innerHTML = '<svg class="spin" xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg> Signing in…';
    });
  }

  if (window.GD_LOGIN_LOCKED_UNTIL && window.GD_LOGIN_LOCKED_EMAIL) {
    var lockInterval = window.setInterval(function(){
      var remaining = updateLoginLock();
      if (remaining === 0) {
        window.clearInterval(lockInterval);
      }
    }, 1000);
    updateLoginLock();
    var emailInput = document.getElementById('email');
    if (emailInput) {
      emailInput.addEventListener('input', function(){
        updateLoginLock();
      });
    }
  }

  // Clear error state on input
  document.querySelectorAll('.f-input').forEach(function(inp){
    inp.addEventListener('input', function(){ inp.classList.remove('has-err'); });
  });
})();
</script>

<?php require __DIR__ . '/includes/auth-mobile-footer.php'; ?>

</body>
</html>

