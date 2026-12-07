<?php
declare(strict_types=1);
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0c1728">
  <meta name="description" content="A thoughtful home for everything you own.">
  <title>Inventory-IQ · Personal inventory</title>
  <link rel="manifest" href="/manifest.json">
  <link rel="stylesheet" href="/assets/app.css">
</head>
<body>
<div class="app-shell">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="/" aria-label="Inventory-IQ home">
      <span class="brand-mark">IQ</span><span><strong>INVENTORY-IQ</strong><small>PERSONAL EDITION</small></span>
    </a>
    <nav class="main-nav" aria-label="Main navigation">
      <span class="nav-label">WORKSPACE</span>
      <a class="nav-link active" href="#overview"><span>▦</span> Overview</a>
      <a class="nav-link" href="#inventory"><span>▤</span> My inventory</a>
      <a class="nav-link" href="#folders"><span>▣</span> Categories & folders</a>
      <a class="nav-link" href="#locations"><span>⌖</span> Locations</a>
      <span class="nav-label">ORGANISE</span>
      <a class="nav-link" href="#documents"><span>▧</span> Documents</a>
      <a class="nav-link" href="#warranties"><span>◷</span> Warranties</a>
      <a class="nav-link" href="#valuations"><span>◇</span> Valuations</a>
      <a class="nav-link" href="#reports"><span>▥</span> Reports</a>
    </nav>
    <div class="sidebar-footer"><span class="status-dot"></span> Personal workspace</div>
  </aside>

  <main class="main-content" id="overview">
    <header class="topbar">
      <button class="icon-button mobile-menu" id="menuToggle" aria-label="Toggle navigation">☰</button>
      <div class="breadcrumb">Workspace <span>/</span> Overview</div>
      <div class="topbar-actions"><span class="privacy-label">PRIVATE WORKSPACE</span><button class="avatar" aria-label="Account">U</button></div>
    </header>

    <section class="page-heading">
      <div><p class="eyebrow">YOUR PERSONAL INVENTORY</p><h1>Everything you own.<br><em>All in one place.</em></h1><p class="intro">A clear picture of your possessions, where they are, and the details that matter.</p></div>
      <button class="primary-button" id="addItemButton">＋ Add an item</button>
    </section>

    <section class="stats-grid" aria-label="Inventory summary">
      <article class="stat-card"><span class="stat-icon mint">▤</span><span class="stat-label">TOTAL ITEMS</span><strong>—</strong><small>Start your catalogue</small></article>
      <article class="stat-card"><span class="stat-icon blue">⌖</span><span class="stat-label">LOCATIONS</span><strong>—</strong><small>Places you store things</small></article>
      <article class="stat-card"><span class="stat-icon amber">◇</span><span class="stat-label">RECORDED VALUE</span><strong>—</strong><small>Add purchase details to calculate</small></article>
      <article class="stat-card"><span class="stat-icon violet">▧</span><span class="stat-label">DOCUMENTS</span><strong>—</strong><small>Receipts, manuals and certificates</small></article>
    </section>

    <section class="content-grid">
      <article class="panel welcome-panel">
        <div class="panel-heading"><div><p class="eyebrow">GETTING STARTED</p><h2>Build your home inventory</h2></div><span class="step-count">01 / 04</span></div>
        <p class="muted">Add a few possessions to create a searchable record of what you own. You can organise each item by category and by its physical location.</p>
        <div class="setup-list">
          <div class="setup-step current"><span>1</span><div><strong>Add your first item</strong><small>Give it a name and add a photo</small></div><b>→</b></div>
          <div class="setup-step"><span>2</span><div><strong>Create your locations</strong><small>Home, garage, room, cupboard or shelf</small></div></div>
          <div class="setup-step"><span>3</span><div><strong>Organise with categories</strong><small>Electronics, furniture, tools and more</small></div></div>
          <div class="setup-step"><span>4</span><div><strong>Keep important documents</strong><small>Attach receipts, manuals and warranties</small></div></div>
        </div>
        <button class="primary-button" id="startButton">Add your first item <span>→</span></button>
      </article>
      <article class="panel side-panel">
        <div class="panel-heading"><div><p class="eyebrow">YOUR SPACE</p><h2>Organise your way</h2></div></div>
        <div class="feature-row"><span class="feature-icon">▣</span><div><strong>Categories & folders</strong><small>Group similar possessions in flexible folders.</small></div></div>
        <div class="feature-row"><span class="feature-icon">⌖</span><div><strong>Physical locations</strong><small>Know exactly where each item is stored.</small></div></div>
        <div class="feature-row"><span class="feature-icon">⌗</span><div><strong>QR identification</strong><small>Give boxes and valuable items their own label.</small></div></div>
        <div class="privacy-note"><span>◈</span><div><strong>Your possessions. Your records.</strong><small>Privacy and data ownership are core design principles.</small></div></div>
      </article>
    </section>
    <footer class="footer">INVENTORY-IQ <span>PERSONAL EDITION · FOUNDATION BUILD</span></footer>
  </main>
</div>
<div class="modal-backdrop" id="itemModal" hidden>
  <section class="modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
    <div class="modal-header"><div><p class="eyebrow">PERSONAL INVENTORY</p><h2 id="modalTitle">Add your first item</h2></div><button class="icon-button" id="closeModal" aria-label="Close">×</button></div>
    <p class="muted">The item editor is the next build step. Your inventory is not yet being saved.</p>
    <label>Item name<input type="text" placeholder="e.g. Samsung television" disabled></label>
    <label>Category<input type="text" placeholder="e.g. Electronics" disabled></label>
    <button class="primary-button" id="modalOkay">Got it</button>
  </section>
</div>
<script src="/assets/app.js" defer></script>
</body>
</html>
