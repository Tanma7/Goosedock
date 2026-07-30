<?php
/**
 * GooseDock — Shared Public Footer
 * Used by home.php, about.php, tenders.php, vendors.php, contact.php
 */
if (!defined('APP_URL')) { require_once __DIR__ . '/../config/config.php'; }
?>
<!-- ══════ FOOTER ══════ -->
<style>
.site-footer{
  position:relative;
  background:
    radial-gradient(circle at 12% 0%, rgba(192,101,74,.08), transparent 50%),
    radial-gradient(circle at 88% 100%, rgba(44,106,84,.06), transparent 50%),
    rgba(255,250,240,.5);
  border-top:1px solid rgba(0,0,0,.08);
  padding:56px 28px 24px;
  margin-top:40px;
  font-family:'Inter',sans-serif;
  overflow:hidden;
}
.site-footer::before {
  content:''; position:absolute; inset:0;
  background:transparent;
  pointer-events:none;
}
.site-footer::after{
  /* Static background band — text marquee lives in a child element below for seamless looping */
  content:'';
  position:absolute; top:0; left:0; right:0;
  height:34px;
  background:linear-gradient(180deg,
    rgba(192,101,74,.10) 0%,
    rgba(192,101,74,.05) 60%,
    transparent 100%);
  border-bottom:1px solid rgba(192,101,74,.20);
  pointer-events:none; z-index:0;
}
/* Seamless marquee — placed inside the footer via JS-free PHP echo */
.ft-marquee{
  position:absolute; top:0; left:0; right:0;
  height:34px;
  overflow:hidden;
  pointer-events:none;
  z-index:1;
}
.ft-marquee-track{
  display:inline-flex;
  align-items:center;
  height:100%;
  white-space:nowrap;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.62rem; font-weight:900; letter-spacing:4px;
  color:rgba(192,101,74,.6);
  text-shadow:0 1px 0 rgba(255,255,255,.6);
  animation:ftWmScroll 32s linear infinite;
  will-change:transform;
}
.ft-marquee-track span{padding:0 24px}
@keyframes ftWmScroll{
  from{transform:translateX(0)}
  to  {transform:translateX(-50%)}
}
@media (prefers-reduced-motion:reduce){
  .site-footer::after{animation:none}
}
.site-footer{padding-top:64px !important}
.site-footer > * { position:relative; z-index:1; }
.footer-wrap { max-width:1280px; margin:0 auto; }

/* Top divider band */
.ft-topband {
  display:flex; align-items:center; gap:14px;
  padding-bottom:24px; margin-bottom:34px;
  border-bottom:1px dashed rgba(192,101,74,.25);
}
.ft-topband-label {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.62rem; font-weight:900; letter-spacing:2.4px;
  color:#FFFEFA;
  -webkit-text-fill-color:#FFFEFA;
  text-transform:uppercase;
  display:inline-flex; align-items:center; gap:10px;
  padding:7px 16px 7px 14px;
  background:linear-gradient(135deg,#c0654a 0%,#a04a30 100%);
  border:1px solid #a04a30;
  border-left:3px solid #FFD9A8;
  box-shadow:
    0 6px 14px rgba(192,101,74,.32),
    0 1px 3px rgba(0,0,0,.08),
    inset 0 1px 0 rgba(255,255,255,.22),
    inset 0 -1px 0 rgba(0,0,0,.12);
  text-shadow:0 1px 2px rgba(80,30,10,.55);
  position:relative;overflow:hidden;
}
.ft-topband-label::before {
  content:''; width:7px; height:7px; border-radius:50%;
  background:#34d488;
  box-shadow:
    0 0 0 2px rgba(52,212,136,.25),
    0 0 8px rgba(52,212,136,.85),
    0 0 16px rgba(52,212,136,.45);
  animation:ftBlink 1.6s ease-in-out infinite;
  flex-shrink:0;
}
.ft-topband-label::after{
  content:'';position:absolute;top:0;bottom:0;left:-40%;width:35%;
  background:linear-gradient(90deg,transparent 0%,rgba(255,255,255,.35) 50%,transparent 100%);
  transform:skewX(-22deg);
  animation:ftBandShine 4.5s ease-in-out infinite;
  pointer-events:none;
}
@keyframes ftBlink { 0%,100%{opacity:1;transform:scale(1)} 50%{opacity:.55;transform:scale(.85)} }
@keyframes ftBandShine { 0%,55%{left:-40%} 80%,100%{left:130%} }
@media (prefers-reduced-motion:reduce){
  .ft-topband-label::before,.ft-topband-label::after{animation:none !important}
}
.ft-topband-line { flex:1; height:1px; background:linear-gradient(90deg,rgba(192,101,74,.45) 0%,rgba(192,101,74,.15) 50%,transparent 100%); }
.ft-topband-socials { display:flex; gap:8px; }
.ft-social {
  width:36px; height:36px; border-radius:50%;
  background:rgba(255,250,240,.7); border:1px solid rgba(0,0,0,.12);
  display:flex; align-items:center; justify-content:center;
  color:#1a1414; text-decoration:none;
  box-shadow:0 4px 10px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.7);
  transition:all .22s cubic-bezier(.4,0,.2,1);
}
.ft-social svg { width:15px; height:15px; }
.ft-social:hover {
  background:#c0654a; color:#fff; border-color:#c0654a;
  transform:translateY(-2px);
  box-shadow:0 8px 18px rgba(192,101,74,.4);
}

/* Grid */
.footer-grid {
  display:grid; grid-template-columns:2.1fr 1fr 1fr 1.5fr;
  gap:44px; margin-bottom:44px;
}

/* Brand column — mirrors the public header wordmark exactly */
.footer-brand .ft-brand{
  display:inline-flex;align-items:center;gap:10px;
  text-decoration:none;
  margin-bottom:18px;
  transition:transform .35s cubic-bezier(.4,0,.2,1);
}
.footer-brand .ft-brand:hover{transform:translateY(-2px)}
.footer-brand .ft-wm-text{
  display:inline-flex;align-items:center;
  line-height:1;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-weight:900;
  font-size:1.85rem;
  letter-spacing:.06em;
  text-transform:uppercase;
  white-space:nowrap;
  transform:perspective(600px) rotateX(2deg);
  transition:transform .35s cubic-bezier(.4,0,.2,1);
}
.footer-brand .ft-brand:hover .ft-wm-text{
  transform:perspective(600px) rotateX(0) translateY(-2px);
}
.footer-brand .ft-wm-goose{
  color:#2c6a54;
  -webkit-text-fill-color:#2c6a54;
  text-shadow:0 1px 2px rgba(44,106,84,.25);
}
.footer-brand .ft-wm-dock{
  margin-left:.08em;
  color:#c0654a;
  -webkit-text-fill-color:#c0654a;
  text-shadow:0 1px 2px rgba(192,101,74,.3);
}
@media (max-width:768px){
  .footer-brand .ft-wm-text{font-size:1.6rem;letter-spacing:.08em}
}
@media (max-width:480px){
  .footer-brand .ft-wm-text{font-size:1.35rem;letter-spacing:.06em}
}

/* Legacy fallback for any place still using <em> wordmark structure */
.footer-brand .nav-logo,
.footer-brand .ft-brand:not(.ft-brand--header) {
  display:inline-flex; align-items:center; gap:10px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:1.4rem; font-weight:900; color:#1a1414;
  text-decoration:none; letter-spacing:-.4px;
  margin-bottom:14px;
  text-shadow:0 2px 6px rgba(0,0,0,.06);
}
.footer-brand .nav-logo span,
.footer-brand .ft-brand:not(.ft-brand--header) em {
  color:#c0654a; font-style:italic;
  text-shadow:0 2px 10px rgba(192,101,74,.2);
  margin-left:-.06em;
}

.footer-brand .ft-logo-mark {
  width:54px; height:54px; border-radius:14px;
  background:linear-gradient(135deg,#FAF9F5,#f0ebe0);
  display:flex; align-items:center; justify-content:center;
  border:1px solid rgba(0,0,0,.08);
  box-shadow:
    0 6px 16px rgba(0,0,0,.18),
    inset 0 1px 0 rgba(255,255,255,.7),
    inset 0 -1px 0 rgba(0,0,0,.08);
  flex-shrink:0;
  transition:transform .35s cubic-bezier(.4,0,.2,1),box-shadow .35s;
}
.footer-brand .ft-brand:hover .ft-logo-mark{
  transform:rotate(-6deg) scale(1.06);
  box-shadow:
    0 10px 22px rgba(0,0,0,.25),
    0 4px 10px rgba(192,101,74,.18),
    inset 0 1px 0 rgba(255,255,255,.8);
}
.footer-brand .ft-logo-mark img{
  height:42px;width:42px;object-fit:contain;display:block;
  filter:drop-shadow(0 2px 4px rgba(44,106,84,.18));
}
@media (max-width:768px){
  .footer-brand .ft-logo-mark{width:48px;height:48px}
  .footer-brand .ft-logo-mark img{height:36px;width:36px}
}
@media (max-width:480px){
  .footer-brand .ft-logo-mark{width:42px;height:42px}
  .footer-brand .ft-logo-mark img{height:32px;width:32px}
}

.footer-brand p {
  color:rgba(26,20,20,.62);
  font-family:'Inter',sans-serif;
  font-size:.88rem; line-height:1.7; margin:0 0 18px;
  max-width:320px;
}
/* "Proudly Made in India" — refined tricolor badge */
.made-india{
  display:inline-flex;align-items:stretch;
  height:42px;
  background:#FFFEFA;
  border:1.5px solid rgba(0,0,0,.12);
  border-radius:0;
  padding:0;
  font-family:'Plus Jakarta Sans',sans-serif;
  box-shadow:
    0 0 0 1px rgba(255,255,255,.7) inset,
    0 8px 18px rgba(0,0,0,.12),
    0 2px 4px rgba(0,0,0,.05);
  overflow:hidden;
  position:relative;
  transition:transform .28s cubic-bezier(.34,1.56,.64,1),box-shadow .28s,border-color .25s;
}
.made-india:hover{
  transform:translateY(-2px) scale(1.02);
  border-color:rgba(255,153,51,.55);
  box-shadow:
    0 0 0 1px rgba(255,255,255,.85) inset,
    0 12px 24px rgba(0,0,0,.16),
    0 0 22px rgba(255,153,51,.35),
    0 0 22px rgba(19,136,8,.28);
}

/* Flag panel — proper aspect, crisp borders between bands */
.made-india .mi-flag{
  width:42px;flex-shrink:0;
  display:flex;align-items:center;justify-content:center;
  background:linear-gradient(180deg,
    #FF9933 0%,    #FF9933 33.33%,
    #FFFFFF 33.33%,#FFFFFF 66.66%,
    #138808 66.66%,#138808 100%);
  border-right:1.5px solid rgba(0,0,0,.12);
  position:relative;
  box-shadow:inset 0 0 0 1px rgba(255,255,255,.5);
}
/* Crisp band dividers + bottom shadow for depth */
.made-india .mi-flag::before{
  content:'';position:absolute;left:0;right:0;
  top:33.33%;height:1px;
  background:linear-gradient(90deg,rgba(0,0,0,.18),rgba(0,0,0,.06),rgba(0,0,0,.18));
  pointer-events:none;
}
.made-india .mi-flag::after{
  content:'';position:absolute;left:0;right:0;
  top:66.66%;height:1px;
  background:linear-gradient(90deg,rgba(0,0,0,.18),rgba(0,0,0,.06),rgba(0,0,0,.18));
  pointer-events:none;
}

/* Ashok Chakra — bigger, crisper, softly rotating */
.made-india .mi-chakra{
  width:18px;height:18px;
  border-radius:50%;
  border:1.6px solid #1f4197;
  background:#fff;
  position:relative;
  box-shadow:
    0 0 0 1px rgba(0,0,0,.08),
    0 1px 2px rgba(0,0,0,.15);
  z-index:1;
}
.made-india .mi-chakra::before{
  content:'';position:absolute;inset:1px;
  border-radius:50%;
  background:
    conic-gradient(from 0deg,
      #1f4197 0deg,#1f4197 5deg,transparent 5deg,transparent 30deg,
      #1f4197 30deg,#1f4197 35deg,transparent 35deg,transparent 60deg,
      #1f4197 60deg,#1f4197 65deg,transparent 65deg,transparent 90deg,
      #1f4197 90deg,#1f4197 95deg,transparent 95deg,transparent 120deg,
      #1f4197 120deg,#1f4197 125deg,transparent 125deg,transparent 150deg,
      #1f4197 150deg,#1f4197 155deg,transparent 155deg,transparent 180deg,
      #1f4197 180deg,#1f4197 185deg,transparent 185deg,transparent 210deg,
      #1f4197 210deg,#1f4197 215deg,transparent 215deg,transparent 240deg,
      #1f4197 240deg,#1f4197 245deg,transparent 245deg,transparent 270deg,
      #1f4197 270deg,#1f4197 275deg,transparent 275deg,transparent 300deg,
      #1f4197 300deg,#1f4197 305deg,transparent 305deg,transparent 330deg,
      #1f4197 330deg,#1f4197 335deg,transparent 335deg,transparent 360deg);
  -webkit-mask:radial-gradient(circle, transparent 30%,#000 31%,#000 100%);
          mask:radial-gradient(circle, transparent 30%,#000 31%,#000 100%);
  animation:miChakraSpin 8s linear infinite;
}
.made-india .mi-chakra::after{
  /* Tiny navy hub at the centre */
  content:'';position:absolute;
  top:50%;left:50%;
  width:3px;height:3px;
  background:#1f4197;border-radius:50%;
  transform:translate(-50%,-50%);
  box-shadow:0 0 0 1px rgba(255,255,255,.5);
  z-index:2;
}
@keyframes miChakraSpin{from{transform:rotate(0)}to{transform:rotate(360deg)}}

/* Text panel — clean dark navy, with tricolor underbar */
.made-india .mi-text{
  display:inline-flex;align-items:center;gap:6px;
  padding:0 16px;
  background:#FFFEFA;
  color:#1a1414;
  font-size:.72rem;font-weight:900;
  letter-spacing:1.6px;text-transform:uppercase;
  white-space:nowrap;
  position:relative;
  text-shadow:0 1px 0 rgba(255,255,255,.7);
}
.made-india .mi-text strong{
  font-weight:900;
  color:#1a1414;
}
.made-india .mi-text .mi-accent{
  color:#FF9933;
  -webkit-text-fill-color:#FF9933;
}
.made-india .mi-text .mi-accent--green{
  color:#138808;
  -webkit-text-fill-color:#138808;
}
/* Tricolor underbar inside the text panel */
.made-india .mi-text::after{
  content:'';position:absolute;left:14px;right:14px;bottom:6px;
  height:2px;
  background:linear-gradient(90deg,
    #FF9933 0%,    #FF9933 33.33%,
    #FFFFFF 33.33%,#FFFFFF 66.66%,
    #138808 66.66%,#138808 100%);
  border:.5px solid rgba(0,0,0,.06);
  opacity:.85;
}

/* Animated diagonal sheen across the whole pill */
.made-india::before{
  content:'';position:absolute;top:0;bottom:0;left:-30%;width:30%;
  background:linear-gradient(90deg,transparent 0%,rgba(255,255,255,.6) 50%,transparent 100%);
  transform:skewX(-20deg);
  animation:miSheen 5s ease-in-out infinite;
  pointer-events:none;z-index:3;
}
@keyframes miSheen{0%,60%{left:-30%}85%,100%{left:130%}}

@media (prefers-reduced-motion:reduce){
  .made-india::before,
  .made-india .mi-chakra::before{animation:none !important}
}
@media (max-width:480px){
  .made-india{height:38px}
  .made-india .mi-flag{width:38px}
  .made-india .mi-chakra{width:16px;height:16px}
  .made-india .mi-text{font-size:.66rem;letter-spacing:1.3px;padding:0 14px}
}

/* Link columns */
.footer-col h5 {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.6rem; text-transform:uppercase; letter-spacing:2.2px;
  color:#c0654a; margin:0 0 14px; font-weight:800;
  padding-bottom:8px; border-bottom:1px dashed rgba(192,101,74,.25);
  display:flex; align-items:center; gap:7px;
  position:relative;
}
.footer-col h5::before {
  content:''; width:4px; height:4px; background:#c0654a;
  box-shadow:0 0 5px rgba(192,101,74,.5);
}
.footer-col ul {
  list-style:none; display:flex; flex-direction:column; gap:3px;
  padding:0; margin:0;
}
.footer-col ul a {
  display:block; padding:5px 10px 5px 8px;
  border-left:2px solid transparent;
  color:rgba(26,20,20,.72);
  font-family:'Inter',sans-serif;
  font-size:.86rem; font-weight:500;
  text-decoration:none;
  transition:all .2s;
}
.footer-col ul a:hover {
  color:#2c6a54; background:rgba(192,101,74,.06);
  border-left-color:#c0654a; padding-left:14px;
}

/* ── Announcements — refined editorial cards ─────────────────── */
.footer-news{display:flex;flex-direction:column;gap:10px}
.fn-item{
  position:relative;
  display:block;
  padding:12px 14px 12px 14px;
  background:linear-gradient(180deg,#FFFEFA 0%,rgba(255,254,250,.85) 100%);
  border:1px solid rgba(192,101,74,.18);
  border-left:3px solid #c0654a;
  box-shadow:0 1px 3px rgba(44,106,84,.04);
  overflow:hidden;
  transition:transform .25s cubic-bezier(.4,0,.2,1),box-shadow .25s,border-color .2s;
}
.fn-item::before{
  content:'';position:absolute;top:0;right:0;
  width:48px;height:48px;
  background:radial-gradient(circle at top right,rgba(192,101,74,.1) 0%,transparent 65%);
  pointer-events:none;
}
.fn-item:hover{
  border-color:rgba(192,101,74,.4);
  border-left-color:#c0654a;
  transform:translateX(3px);
  box-shadow:0 8px 18px rgba(192,101,74,.12),0 2px 4px rgba(0,0,0,.04);
}
.fn-item--green{border-left-color:#2c6a54}
.fn-item--green::before{background:radial-gradient(circle at top right,rgba(44,106,84,.1) 0%,transparent 65%)}
.fn-item--green:hover{border-color:rgba(44,106,84,.4);border-left-color:#2c6a54;box-shadow:0 8px 18px rgba(44,106,84,.12),0 2px 4px rgba(0,0,0,.04)}

.fn-badge{
  display:inline-flex;align-items:center;gap:5px;
  padding:3px 9px 3px 8px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.56rem;font-weight:800;
  letter-spacing:1.5px;text-transform:uppercase;
  background:#c0654a;
  color:#FFFFFF !important;
  -webkit-text-fill-color:#FFFFFF !important;
  text-shadow:0 1px 2px rgba(0,0,0,.4);
  border:1px solid #a04a30;
  border-radius:0;
  box-shadow:
    0 2px 5px rgba(192,101,74,.32),
    inset 0 1px 0 rgba(255,255,255,.28),
    inset 0 -1px 0 rgba(0,0,0,.1);
  margin-bottom:6px;
  position:relative;z-index:1;
}
.fn-badge::before{
  content:'';width:5px;height:5px;border-radius:50%;
  background:#FFFEFA;
  box-shadow:0 0 6px rgba(255,255,255,.85);
  animation:fnBadgeBlink 1.6s ease-in-out infinite;
}
.fn-badge.green{
  background:#2c6a54;
  border-color:#1d4a3a;
  box-shadow:
    0 2px 5px rgba(44,106,84,.32),
    inset 0 1px 0 rgba(255,255,255,.22),
    inset 0 -1px 0 rgba(0,0,0,.1);
}
@keyframes fnBadgeBlink{0%,100%{opacity:1}50%{opacity:.45}}
@media (prefers-reduced-motion:reduce){
  .fn-badge::before{animation:none}
}

.fn-item p{
  font-family:'Inter',sans-serif;
  color:rgba(26,20,20,.78);
  font-size:.8rem;
  line-height:1.5;
  margin:0;
  font-weight:500;
  position:relative;z-index:1;
}
.fn-item:hover p{color:#1a1414}

/* Bottom row */
.footer-bottom {
  display:flex; align-items:center; justify-content:space-between;
  padding-top:22px;
  border-top:1px solid rgba(0,0,0,.08);
  flex-wrap:wrap; gap:14px;
}
.footer-bottom p {
  font-family:'Inter',sans-serif;
  color:rgba(26,20,20,.5); font-size:.78rem;
  margin:0;
}
.footer-bottom p strong {
  color:#c0654a; font-family:'Plus Jakarta Sans',sans-serif;
  font-weight:800; letter-spacing:.5px;
}
.footer-legal { display:flex; gap:22px; }
.footer-legal a {
  color:rgba(26,20,20,.55);
  font-family:'Inter',sans-serif;
  font-size:.78rem; font-weight:500;
  text-decoration:none; transition:color .2s;
}
.footer-legal a:hover { color:#2c6a54; }

@media(max-width:960px) { .footer-grid { grid-template-columns:1fr 1fr; gap:32px; } .footer-brand { grid-column:1 / -1; } }
@media(max-width:540px) { .footer-grid { grid-template-columns:1fr; gap:28px; } .footer-bottom { flex-direction:column; text-align:center; } .footer-legal { justify-content:center; flex-wrap:wrap; } }
</style>

<footer class="site-footer">
  <!-- Seamless marquee watermark — runs across the very top of the footer -->
  <div class="ft-marquee" aria-hidden="true">
    <div class="ft-marquee-track">
      <?php
      $__ftMarqueeUnit = 'GOOSEDOCK ◆ INDIA ◆ ';
      // Print the same content twice — animation translates -50% so the second
      // copy slides into the first copy's position seamlessly with no gap.
      for ($__ftLoop = 0; $__ftLoop < 2; $__ftLoop++) {
          echo '<span>' . str_repeat($__ftMarqueeUnit, 12) . '</span>';
      }
      ?>
    </div>
  </div>

  <div class="footer-wrap">

    <!-- Top band: LIVE · separator · socials -->
    <div class="ft-topband">
      <span class="ft-topband-label">Live · Connected · Verified</span>
      <span class="ft-topband-line"></span>
      <div class="ft-topband-socials">
        <!-- INSTAGRAM — flat solid magenta with subtle white glow -->
        <a href="https://www.instagram.com/goosedock?igsh=MTIxcnFzeThsZXB3Mg%3D%3D&utm_source=qr" target="_blank" rel="noopener" class="ft-social ft-social--ig" aria-label="Instagram">
          <svg viewBox="0 0 24 24" aria-hidden="true">
            <!-- Authentic Instagram glyph: rounded square camera body + lens + viewfinder dot -->
            <rect x="2" y="2" width="20" height="20" rx="5.5" ry="5.5" fill="#E1306C"/>
            <circle cx="12" cy="12" r="4.2" fill="none" stroke="#fff" stroke-width="1.7"/>
            <circle cx="17.6" cy="6.4" r="1.1" fill="#fff"/>
          </svg>
        </a>

        <!-- WHATSAPP — green rounded square (app-icon style) with white speech-bubble glyph -->
        <a href="https://wa.me/919993099947" target="_blank" rel="noopener" class="ft-social ft-social--wa" aria-label="WhatsApp">
          <svg viewBox="0 0 512 512" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
            <!-- Rounded square background (matches the WhatsApp app-icon shape) -->
            <rect x="0" y="0" width="512" height="512" rx="116" ry="116" fill="#25D366"/>
            <!-- White speech-bubble + phone-receiver glyph, centered -->
            <path fill="#FFFFFF" fill-rule="evenodd" clip-rule="evenodd" d="M256 96c-88.366 0-160 71.634-160 160 0 28.275 7.488 54.781 20.6 77.737L96 416l85.026-20.16C204.107 408.81 229.486 416 256 416c88.366 0 160-71.634 160-160s-71.634-160-160-160zm94.166 226.118c-3.96 11.123-22.987 21.279-32.13 22.642-8.21 1.227-18.581 1.74-29.97-1.873-6.906-2.19-15.769-5.122-27.123-10.018-47.71-20.598-78.86-68.624-81.236-71.794-2.378-3.17-19.421-25.798-19.421-49.205 0-23.405 12.293-34.91 16.652-39.667 4.36-4.755 9.519-5.945 12.69-5.945s6.342.032 9.118.171c2.926.146 6.846-1.108 10.708 8.169 3.96 9.522 13.479 32.927 14.671 35.305 1.192 2.378 1.987 5.153.397 8.323-1.59 3.171-2.385 5.153-4.755 7.927-2.371 2.776-4.978 6.196-7.115 8.323-2.371 2.366-4.84 4.933-2.078 9.685 2.762 4.752 12.293 20.298 26.4 32.881 18.135 16.166 33.435 21.18 38.193 23.557 4.755 2.378 7.521 1.984 10.299-1.187 2.776-3.171 11.892-13.886 15.063-18.638 3.171-4.755 6.341-3.964 10.701-2.378 4.36 1.585 27.731 13.087 32.487 15.464 4.756 2.378 7.927 3.567 9.118 5.55 1.187 1.984 1.187 11.502-2.778 22.625z"/>
          </svg>
        </a>
      </div>
      <style>
      /* ── Flat social icons with subtle white glow ─────────────── */
      .ft-social--ig,
      .ft-social--wa{
        width:42px !important;height:42px !important;
        background:transparent !important;
        border:0 !important;
        padding:0 !important;
        border-radius:12px !important;
        display:inline-flex;align-items:center;justify-content:center;
        position:relative;
        box-shadow:0 0 0 2px rgba(255,255,255,.6), 0 4px 12px rgba(0,0,0,.10);
        transition:transform .22s cubic-bezier(.34,1.56,.64,1),box-shadow .22s;
      }
      .ft-social--ig svg,
      .ft-social--wa svg{
        width:38px;height:38px;display:block;
      }
      .ft-social--ig svg{border-radius:11px}   /* matches IG glyph rounded-square shape */
      .ft-social--wa svg{border-radius:11px}   /* matches new WhatsApp app-icon shape */
      /* Subtle white halo — gentler than before */
      .ft-social--ig{
        filter:drop-shadow(0 0 4px rgba(255,255,255,.6)) drop-shadow(0 2px 4px rgba(225,48,108,.22));
      }
      .ft-social--wa{
        filter:drop-shadow(0 0 4px rgba(255,255,255,.6)) drop-shadow(0 2px 4px rgba(37,211,102,.22));
      }
      .ft-social--ig:hover,
      .ft-social--wa:hover{
        transform:translateY(-2px) scale(1.06);
        box-shadow:0 0 0 3px rgba(255,255,255,.85), 0 8px 18px rgba(0,0,0,.12);
      }
      .ft-social--ig:hover{
        filter:drop-shadow(0 0 6px rgba(255,255,255,.85)) drop-shadow(0 4px 8px rgba(225,48,108,.4));
      }
      .ft-social--wa:hover{
        filter:drop-shadow(0 0 6px rgba(255,255,255,.85)) drop-shadow(0 4px 8px rgba(37,211,102,.45));
      }
      </style>
    </div>

    <div class="footer-grid">

      <!-- Brand column -->
      <div class="footer-brand">
        <a href="<?= APP_URL ?>/index.php" class="ft-brand ft-brand--header">
          <span class="ft-logo-mark">
            <img src="<?= APP_URL ?>/assets/img/logo.png" alt="">
          </span>
          <span class="ft-wm-text">
            <span class="ft-wm-goose">GOOSE</span><span class="ft-wm-dock">DOCK</span>
          </span>
        </a>
        <p>India's first anonymous private security tender platform. PSARA-verified agencies, transparent bidding, zero middlemen — procurement reimagined.</p>

        <!-- Quick contact strip -->
        <div class="ft-contact">
          <a href="mailto:info@goosedock.com" class="ft-contact-row">
            <span class="ft-contact-icn ft-contact-icn--mail">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>
            </span>
            <span class="ft-contact-text">
              <span class="ft-contact-label">Email</span>
              <span class="ft-contact-val">info@goosedock.com</span>
            </span>
          </a>
          <a href="tel:+919993099947" class="ft-contact-row">
            <span class="ft-contact-icn ft-contact-icn--phone">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.37 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.33 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
            </span>
            <span class="ft-contact-text">
              <span class="ft-contact-label">Phone · WhatsApp</span>
              <span class="ft-contact-val">+91 99930 99947</span>
            </span>
          </a>
        </div>

        <div class="made-india" title="Proudly Made in India">
          <span class="mi-flag" aria-hidden="true"><span class="mi-chakra"></span></span>
          <span class="mi-text"><strong>Proudly Made in India</strong></span>
        </div>
      </div>
      <style>
      .ft-contact{display:flex;flex-direction:column;gap:8px;margin:14px 0 18px}
      .ft-contact-row{
        display:flex;align-items:center;gap:10px;
        padding:8px 12px;
        background:rgba(255,254,250,.55);
        border:1px solid rgba(192,101,74,.22);
        border-left:3px solid #c0654a;
        text-decoration:none;color:inherit;
        transition:background .2s,border-color .2s,transform .2s;
      }
      .ft-contact-row:hover{
        background:#FFFEFA;
        border-color:#c0654a;
        border-left-color:#c0654a;
        transform:translateX(2px);
        box-shadow:0 4px 12px rgba(192,101,74,.14);
      }
      .ft-contact-icn{
        width:30px;height:30px;flex-shrink:0;
        display:inline-flex;align-items:center;justify-content:center;
        background:#c0654a;color:#FFFEFA;
        box-shadow:0 2px 6px rgba(192,101,74,.35),inset 0 1px 0 rgba(255,255,255,.22);
      }
      .ft-contact-icn svg{width:14px;height:14px}
      .ft-contact-icn--phone{background:#2c6a54;box-shadow:0 2px 6px rgba(44,106,84,.35),inset 0 1px 0 rgba(255,255,255,.22)}
      .ft-contact-text{display:flex;flex-direction:column;gap:1px;min-width:0}
      .ft-contact-label{
        font-family:'Plus Jakarta Sans',sans-serif;
        font-size:.55rem;font-weight:800;letter-spacing:1.4px;
        color:#c0654a;text-transform:uppercase;line-height:1;
      }
      .ft-contact-val{
        font-family:'Plus Jakarta Sans',sans-serif;
        font-size:.82rem;font-weight:700;color:#1a1414;
        letter-spacing:-.1px;line-height:1.25;
        white-space:nowrap;overflow:hidden;text-overflow:ellipsis;
      }
      .ft-contact-row:hover .ft-contact-val{color:#c0654a}
      @media (max-width:640px){
        .ft-contact{margin:12px 0 14px}
        .ft-contact-row{padding:7px 10px}
        .ft-contact-icn{width:28px;height:28px}
        .ft-contact-val{font-size:.78rem}
      }
      </style>

      <!-- Platform -->
      <div class="footer-col">
        <h5>Platform</h5>
        <ul>
          <li><a href="<?= APP_URL ?>/index.php">Home</a></li>
          <li><a href="<?= APP_URL ?>/about.php">About Us</a></li>
          <li><a href="<?= APP_URL ?>/index.php#how-it-works">How It Works</a></li>
          <li><a href="<?= APP_URL ?>/vendors.php">Browse Vendors</a></li>
          <li><a href="<?= APP_URL ?>/tenders.php">Live Tenders</a></li>
          <li><a href="<?= APP_URL ?>/contact.php">Contact Us</a></li>
        </ul>
      </div>

      <!-- For Agencies -->
      <div class="footer-col">
        <h5>For Agencies</h5>
        <ul>
          <li><a href="<?= APP_URL ?>/register.php?tab=agency">Register Agency</a></li>
          <li><a href="<?= APP_URL ?>/login.php">Agency Login</a></li>
          <li><a href="<?= APP_URL ?>/pricing.php">Pricing Plans</a></li>
        </ul>
        <h5 style="margin-top:24px;">Support</h5>
        <ul>
          <li><a href="<?= APP_URL ?>/contact.php">FAQ</a></li>
          <li><a href="https://wa.me/919993099947" target="_blank" rel="noopener">WhatsApp Support</a></li>
        </ul>
      </div>

      <!-- Announcements -->
      <div class="footer-col">
        <h5>★ Announcements</h5>
        <div class="footer-news">
          <div class="fn-item">
            <span class="fn-badge">Premium</span>
            <p>Unlimited bids at 1% commission — Premium plan now live</p>
          </div>
          <div class="fn-item">
            <span class="fn-badge green">New</span>
            <p>VIP Protection service category added for high-profile events</p>
          </div>
          <div class="fn-item">
            <span class="fn-badge green">Update</span>
            <p>PSARA verification badge now live on all agency profiles</p>
          </div>
        </div>
      </div>

    </div>

    <div class="footer-bottom">
      <p>© <?= date('Y') ?> GooseDock All rights reserved. · Built by <strong>SOLVETAA</strong></p>
      <div class="footer-legal">
        <a href="<?= APP_URL ?>/privacy.php">Privacy Policy</a>
        <a href="<?= APP_URL ?>/terms.php">Terms of Service</a>
        <a href="<?= APP_URL ?>/refund.php">Refund Policy</a>
      </div>
    </div>

  </div>
</footer>

<?php
/* Status stories viewer — adds Instagram-style modal that any .gd-story-btn opens */
require_once __DIR__ . '/status-viewer.php';
?>

<script>
/* Hide fixed public rails when footer is in viewport */
(function(){
  var f = document.querySelector('.site-footer');
  if (!f || !('IntersectionObserver' in window)) return;
  var io = new IntersectionObserver(function(entries){
    entries.forEach(function(e){
      document.body.classList.toggle('footer-in-view', e.isIntersecting);
    });
  }, { rootMargin: '0px 0px -20px 0px' });
  io.observe(f);
})();
</script>
<style>
body.footer-in-view .gd-public-left-rail,
body.footer-in-view .gd-public-right-rail {
  opacity: 0;
  transform: translateY(20px);
  pointer-events: none;
  transition: opacity .3s, transform .3s;
}
.gd-public-left-rail, .gd-public-right-rail {
  transition: opacity .3s, transform .3s, top .28s cubic-bezier(.4,0,.2,1);
}
</style>
<?php if (!empty($extraJs)): ?>
<script><?= $extraJs ?></script>
<?php endif; ?>
</body>
</html>

