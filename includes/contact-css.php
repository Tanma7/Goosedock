<?php
/* Returns the editorial CSS for contact.php as a string */
return <<<CSS
/* ══════════ Contact — Editorial ══════════ */
.container { max-width:1160px; margin:0 auto; padding:0 28px; }

/* Hero */
.contact-hero {
  position:relative; text-align:center;
  padding:72px 28px 56px;
  background:
    radial-gradient(circle at 15% 25%, rgba(192,101,74,.1), transparent 45%),
    radial-gradient(circle at 85% 75%, rgba(44,106,84,.08), transparent 50%);
  border-bottom:1px solid rgba(26,20,20,.1);
}
.contact-hero::after {
  content:''; position:absolute; bottom:-1px; left:50%; transform:translateX(-50%);
  width:80px; height:3px; background:#c0654a; box-shadow:0 0 10px rgba(192,101,74,.4);
}
.contact-hero .s-label {
  display:inline-flex; align-items:center; gap:10px;
  padding:9px 22px 9px 16px;
  background:rgba(255,250,240,.75);
  border:1px solid #c0654a; border-radius:0;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.68rem; font-weight:800; letter-spacing:2.4px; text-transform:uppercase;
  color:#2c6a54; margin-bottom:22px;
  position:relative; overflow:hidden;
  box-shadow:
    0 8px 22px rgba(192,101,74,.2),
    inset 0 1px 0 rgba(255,255,255,.7),
    inset 0 -1px 0 rgba(192,101,74,.2);
  -webkit-background-clip:initial !important;
  -webkit-text-fill-color:#2c6a54 !important;
  background-clip:initial !important;
}
.contact-hero .s-label::before {
  content:''; position:absolute; top:0; bottom:0; left:-40%;
  width:35%; background:rgba(255,255,255,.55);
  transform:skewX(-22deg); animation:contactShine 5s ease-in-out infinite;
  pointer-events:none;
}
@keyframes contactShine { 0%,45%{left:-40%} 70%,100%{left:140%} }
.contact-hero .s-label i { color:#c0654a; filter:drop-shadow(0 1px 2px rgba(192,101,74,.5)); position:relative; z-index:1; }
.contact-hero h1 {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:clamp(2rem,4.6vw,3.2rem); font-weight:900;
  color:#1a1414 !important; margin:0 auto 18px;
  max-width:760px; line-height:1.1; letter-spacing:-1.2px;
}
.contact-hero h1 span {
  color:#c0654a !important; font-style:italic;
  background:none !important;
  -webkit-text-fill-color:#c0654a !important;
  text-shadow:0 2px 12px rgba(192,101,74,.25);
}
.contact-hero > .container > p {
  font-family:'Inter',sans-serif;
  font-size:1rem; color:#6b6b6b;
  max-width:620px; margin:0 auto; line-height:1.7;
}

/* Sections */
.section { padding:68px 28px; }
.section:nth-child(even) { background:rgba(255,250,240,.5); }

/* Channel cards */
.channels-grid {
  display:grid; grid-template-columns:repeat(3,1fr);
  gap:18px; max-width:1120px; margin:0 auto;
}
.channel-card {
  position:relative;
  background:linear-gradient(180deg,#fffbf2 0%,#fff 100%);
  border:1px solid rgba(26,20,20,.1);
  border-top:3px solid #c0654a;
  border-radius:0; padding:26px 24px;
  box-shadow:0 10px 24px rgba(0,0,0,.08),0 2px 6px rgba(0,0,0,.04),inset 0 1px 0 rgba(255,255,255,.85);
  transition:all .35s cubic-bezier(.4,0,.2,1);
  overflow:hidden;
}
.channel-card::before {
  content:''; position:absolute; inset:0;
  background:transparent;
  pointer-events:none;
}
.channel-card > * { position:relative; z-index:1; }
.channel-card:hover {
  transform:translateY(-4px); border-top-color:#2c6a54;
  box-shadow:0 20px 40px rgba(192,101,74,.18),0 6px 14px rgba(0,0,0,.08);
}
.channel-icon {
  width:52px; height:52px; border-radius:50%;
  background:radial-gradient(circle at 30% 25%,#2c6a54 0%,#2c6a54 35%,#2c6a54 65%,#2c6a54 100%);
  color:#fffbf2;
  display:flex; align-items:center; justify-content:center;
  font-size:1.3rem; margin-bottom:14px;
  border:1px solid rgba(44,106,84,.4);
  box-shadow:0 10px 22px rgba(44,106,84,.5),0 3px 8px rgba(0,0,0,.1),inset 0 3px 5px rgba(255,255,255,.45),inset 0 -3px 5px rgba(44,106,84,.35),inset 2px 2px 4px rgba(255,255,255,.25);
  transform:perspective(260px) rotateX(10deg) rotateY(-10deg);
  transition:transform .35s cubic-bezier(.4,0,.2,1);
  position:relative;
}
.channel-icon::before {
  content:''; position:absolute; top:4px; left:8px;
  width:14px; height:9px; border-radius:50%;
  background:radial-gradient(ellipse,rgba(255,255,255,.5),rgba(255,255,255,0) 70%);
}
.channel-card:hover .channel-icon { transform:perspective(260px) rotateX(0) rotateY(0) scale(1.06); }
.channel-card:nth-child(2) .channel-icon {
  background:radial-gradient(circle at 30% 25%,#f5c8a8 0%,#c0654a 35%,#c0654a 65%,#c0654a 100%);
  border:1px solid rgba(192,101,74,.4);
  box-shadow:0 10px 22px rgba(192,101,74,.5),0 3px 8px rgba(0,0,0,.1),inset 0 3px 5px rgba(255,255,255,.5),inset 0 -3px 5px rgba(192,101,74,.35),inset 2px 2px 4px rgba(255,255,255,.3);
}
.channel-card:nth-child(3) .channel-icon {
  background:radial-gradient(circle at 30% 25%,#2c6a54,#2c6a54 60%,#2c6a54 100%);
  box-shadow:0 10px 22px rgba(0,0,0,.4),inset 0 2px 0 rgba(255,255,255,.2),inset 0 -2px 0 rgba(0,0,0,.12);
}
.channel-card h4 {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:1rem; font-weight:800; color:#1a1414;
  margin:0 0 8px; letter-spacing:-.2px;
}
.channel-card p {
  font-family:'Inter',sans-serif;
  font-size:.88rem; color:#6b6b6b; line-height:1.6;
  margin:0 0 14px;
}
.channel-link {
  display:inline-flex; align-items:center; gap:6px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.74rem; font-weight:800; letter-spacing:.8px; text-transform:uppercase;
  color:#2c6a54; text-decoration:none;
  padding:7px 12px; border:1px solid rgba(44,106,84,.3);
  transition:all .2s;
}
.channel-link:hover { background:#2c6a54; color:#fffbf2; border-color:#2c6a54; }

/* ══════ Contact layout — stacked, centered ══════ */
.contact-grid {
  display:flex; flex-direction:column; gap:20px;
  max-width:820px; margin:0 auto;
}

/* Info strip on TOP — charcoal editorial band with 4 channels */
.contact-info-card {
  position:relative;
  background:linear-gradient(135deg,#2c6a54 0%,#2c6a54 100%);
  border:1px solid rgba(192,101,74,.4);
  border-left:3px solid #c0654a;
  border-radius:0; padding:20px 26px;
  color:#FAF9F5;
  box-shadow:0 12px 26px rgba(0,0,0,.07),0 3px 8px rgba(192,101,74,.12);
  overflow:hidden;
}
.contact-info-card::before {
  content:''; position:absolute; inset:0;
  background:
    radial-gradient(circle at 10% 20%, rgba(192,101,74,.18), transparent 50%),
    radial-gradient(circle at 90% 80%, rgba(44,106,84,.2), transparent 55%),
    none;
  pointer-events:none;
}
.contact-info-card::after { display:none; }
.contact-info-card > * { position:relative; z-index:1; }
.contact-info-card h3 { display:none; }

/* Form card — cream editorial, centered */
.contact-form-card {
  position:relative;
  background:linear-gradient(180deg,#fffbf2 0%,#fff 100%);
  border:1px solid rgba(26,20,20,.1);
  border-left:3px solid #2c6a54;
  border-radius:0; padding:36px 40px;
  box-shadow:0 14px 32px rgba(44,106,84,.1),0 3px 8px rgba(0,0,0,.04),inset 0 1px 0 rgba(255,255,255,.8);
  overflow:hidden;
}
.contact-form-card::before {
  content:''; position:absolute; inset:0;
  background:transparent;
  pointer-events:none;
}
.contact-form-card > * { position:relative; z-index:1; }

.form-eyebrow {
  display:inline-flex; align-items:center; gap:8px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.58rem; font-weight:800; letter-spacing:1.8px;
  color:#c0654a; text-transform:uppercase;
  padding:4px 10px; background:rgba(192,101,74,.1);
  border:1px solid rgba(192,101,74,.3);
  margin-bottom:14px;
}
.form-eyebrow::before {
  content:''; width:5px; height:5px; background:#c0654a;
  box-shadow:0 0 5px rgba(192,101,74,.6);
  animation:formBlink 1.8s infinite;
}
@keyframes formBlink { 0%,100%{opacity:1} 50%{opacity:.4} }

.contact-form-card h2 {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:1.7rem; font-weight:900; color:#1a1414;
  margin:0 0 8px; letter-spacing:-.6px; line-height:1.15;
}
.contact-form-card h2 em { color:#c0654a; font-style:italic; }
.contact-form-card > p {
  font-family:'Inter',sans-serif;
  color:#6b6b6b; font-size:.92rem; line-height:1.6;
  margin:0 0 26px; padding-bottom:20px;
  border-bottom:1px dashed rgba(192,101,74,.25);
}
.contact-info-card h3 {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:1.2rem; font-weight:900; color:#fffbf2;
  margin:0 0 18px; letter-spacing:-.3px;
}

.form-row { display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:16px; }
.form-group { display:flex; flex-direction:column; gap:6px; }
.form-group label {
  display:flex; align-items:center; gap:6px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.58rem; font-weight:800; letter-spacing:1.4px;
  color:#c0654a; text-transform:uppercase;
  padding-left:2px;
}
.form-group label::before {
  content:''; width:3px; height:10px; background:#c0654a;
  box-shadow:0 0 4px rgba(192,101,74,.4);
}
.req { color:#dc2626; }
.form-control {
  width:100%; padding:11px 14px;
  background:#fff; color:#1a1414;
  border:1px solid rgba(26,20,20,.15); border-left:3px solid transparent; border-radius:0;
  font-family:'Inter',sans-serif; font-size:.9rem; font-weight:500;
  outline:none; box-sizing:border-box;
  box-shadow:inset 0 2px 4px rgba(0,0,0,.05);
  transition:all .22s;
}
.form-control::placeholder { color:rgba(26,20,20,.35); }
.form-control:focus { border-color:#c0654a; border-left-color:#c0654a; box-shadow:0 0 0 3px rgba(192,101,74,.15),inset 0 2px 4px rgba(0,0,0,.04); }
.form-control.invalid { border-color:#dc2626; background:rgba(220,38,38,.03); }
.form-control.valid { border-color:#059669; }
textarea.form-control { min-height:130px; resize:vertical; font-family:'Inter',sans-serif !important; }
.field-error {
  display:none;
  font-family:'Inter',sans-serif;
  font-size:.72rem; color:#dc2626; margin-top:4px; font-style:italic;
}
.field-error.show { display:block; }

.form-footer {
  display:flex; align-items:center; justify-content:space-between;
  gap:20px; margin-top:24px; padding-top:22px;
  border-top:1px dashed rgba(192,101,74,.25);
  flex-wrap:wrap;
}
.form-footer .secure-note {
  display:inline-flex; align-items:center; gap:6px;
  font-family:'Inter',sans-serif;
  font-size:.78rem; color:#6b6b6b; font-style:italic;
}
.form-footer .secure-note i { color:#059669; }

.btn {
  display:inline-flex; align-items:center; gap:10px;
  padding:13px 26px; border-radius:10px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.76rem; font-weight:800; letter-spacing:1.3px;
  text-transform:uppercase; text-decoration:none;
  cursor:pointer; border:none; transition:all .25s cubic-bezier(.4,0,.2,1);
  position:relative; overflow:hidden;
}
.btn-primary {
  color:#FAF9F5;
  background:linear-gradient(180deg,#2c6a54 0%,#2c6a54 60%,#2c6a54 100%);
  border:1px solid #2c6a54;
  border-radius:10px;
  box-shadow:0 6px 14px rgba(44,106,84,.35),0 2px 4px rgba(0,0,0,.08),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.15);
  text-shadow:0 1px 2px rgba(0,0,0,.35);
}
.btn-primary::before {
  content:''; position:absolute; top:0; left:-100%; width:40%; height:100%;
  background:linear-gradient(90deg,transparent,rgba(255,255,255,.25),transparent);
  animation:btnShine 3.5s ease-in-out infinite;
}
@keyframes btnShine { 0%,70%{left:-100%} 100%{left:160%} }
.btn-primary:hover {
  color:#FAF9F5;
  box-shadow:0 10px 20px rgba(44,106,84,.45),0 3px 6px rgba(0,0,0,.1),inset 0 1px 0 rgba(255,255,255,.22),inset 0 -1px 0 rgba(0,0,0,.18);
  transform:translateY(-1px);
}
.btn-primary i { transition:transform .25s; position:relative; z-index:1; }
.btn-primary:hover i { transform:translateX(3px); }

.alert {
  display:flex; align-items:center; gap:12px;
  padding:12px 16px; margin-bottom:16px;
  font-family:'Inter',sans-serif; font-size:.88rem;
  border-radius:0; border-left:3px solid;
}
.alert-success { background:rgba(5,150,105,.08); color:#059669; border-left-color:#059669; }
.alert-danger { background:rgba(220,38,38,.08); color:#dc2626; border-left-color:#dc2626; }

/* Info card — 2x2 grid for readability */
.info-items-row { display:grid; grid-template-columns:1fr 1fr; gap:14px 28px; margin-bottom:0; }
.info-item { display:flex; align-items:center; gap:12px; min-width:0; padding:4px 0; }
.info-icon {
  width:38px; height:38px; border-radius:50%;
  background:radial-gradient(circle at 30% 25%,#f5c8a8 0%,#c0654a 35%,#c0654a 65%,#c0654a 100%);
  color:#fffbf2;
  display:flex; align-items:center; justify-content:center;
  font-size:.88rem; flex-shrink:0;
  border:1px solid rgba(192,101,74,.4);
  box-shadow:0 10px 22px rgba(192,101,74,.5),0 3px 8px rgba(0,0,0,.1),inset 0 3px 5px rgba(255,255,255,.5),inset 0 -3px 5px rgba(192,101,74,.35),inset 2px 2px 4px rgba(255,255,255,.3);
  transform:perspective(260px) rotateX(10deg) rotateY(-10deg);
  transition:transform .35s cubic-bezier(.4,0,.2,1);
}
.info-text { display:flex; flex-direction:column; min-width:0; }
.info-text strong {
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.62rem; font-weight:800; letter-spacing:1.4px;
  color:#c0654a; text-transform:uppercase;
}
.info-text span {
  font-family:'Inter',sans-serif;
  font-size:.82rem; color:#FAF9F5; font-weight:500; margin-top:2px;
  white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
  display:block;
}
.info-text { min-width:0; flex:1; }
.info-divider { border:none; border-top:1px dashed rgba(192,101,74,.3); margin:16px 0; }

.social-row { display:flex; gap:8px; margin-bottom:4px; }
.social-btn {
  width:36px; height:36px; border-radius:50%;
  background:rgba(255,250,240,.08); color:#FAF9F5;
  border:1px solid rgba(192,101,74,.3);
  display:flex; align-items:center; justify-content:center;
  font-size:.88rem; text-decoration:none;
  transition:all .2s;
}
.social-btn:hover {
  background:#c0654a; color:#fffbf2; border-color:#c0654a;
  transform:translateY(-2px);
  box-shadow:0 6px 14px rgba(192,101,74,.4);
}

@media (max-width:900px) {
  .channels-grid { grid-template-columns:1fr; }
  .contact-grid { grid-template-columns:1fr; }
  .form-row, .info-items-row { grid-template-columns:1fr; }
}
CSS;
