<?php
// mini_games/mini_5.php
// Course d'orientation (mini_5)
// Doit être inclus par play_minigame.php qui fournit : $pdo, $mini_id, $game_id, session, etc.
if(empty($game_id)){
  $game_id = 25;
}

if (!isset($pdo) || !isset($mini_id)) {
  echo "<div class='alert'>Contexte invalide pour le mini-jeu d'orientation.</div>";
  return;
}

// Récupération des zones depuis la table orientation_coordonee
$stmt = $pdo->prepare('SELECT zone_num, latitude, longitude, directions, objet_nom, panneau_image FROM orientation_coordonee ORDER BY zone_num ASC');
$stmt->execute();
$zones = $stmt->fetchAll();

if (!$zones || count($zones) === 0) {
  echo "<div class='alert'>Aucune zone d'orientation trouvée pour ce mini-jeu.</div>";
  return;
}

$csrf = $_SESSION['csrf_token'] ?? '';

// Format zones pour JS — clés alignées avec les colonnes BDD
$jsZones = [];
foreach ($zones as $z) {
  $jsZones[] = [
    'zone_num'    => (int)$z['zone_num'],
    'lat'         => (float)$z['latitude'],
    'lng'         => (float)$z['longitude'],
    'directions'  => $z['directions']    ?? '',   // ✅ clé correcte
    'object_name' => $z['objet_nom']     ?? '',   // ✅ clé correcte
    'image'       => $z['panneau_image'] ?? '',   // ✅ clé correcte
  ];
}
?>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
  /* ── Variables ── */
  :root {
    --bg: #07111f;
    --surface: rgba(255, 255, 255, 0.04);
    --border: rgba(255, 255, 255, 0.07);
    --accent: #00e5a0;
    --accent2: #3da9fc;
    --warn: #ffb800;
    --danger: #ff4f4f;
    --text: #deeaf8;
    --muted: rgba(222, 234, 248, 0.55);
    --font-head: 'Bebas Neue', sans-serif;
    --font-body: 'DM Sans', sans-serif;
    --radius: 12px;
    --r-sm: 8px;
  }

  #o5-wrap * {
    font-family: var(--font-body);
    color: var(--text);
    box-sizing: border-box;
  }

  /* ── Layout ── */
  #o5-wrap {
    display: flex;
    flex-direction: column;
    gap: 14px;
    background: transparent;
  }

  /* ── Top bar ── */
  .o5-topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
  }

  .o5-title {
    font-family: var(--font-head);
    font-size: 26px;
    letter-spacing: 1.5px;
    color: var(--accent);
    margin: 0;
    line-height: 1;
  }

  .o5-subtitle {
    font-size: 13px;
    color: var(--muted);
    margin-top: 3px;
  }

  /* ── Timer ── */
  .o5-timer-wrap {
    display: flex;
    align-items: center;
    gap: 10px;
    background: rgba(0, 229, 160, 0.06);
    border: 1px solid rgba(0, 229, 160, 0.2);
    border-radius: var(--r-sm);
    padding: 8px 14px;
  }

  .o5-timer {
    font-family: var(--font-head);
    font-size: 28px;
    letter-spacing: 2px;
    color: var(--accent);
    line-height: 1;
    transition: color 0.3s;
  }

  .o5-timer.warn {
    color: var(--warn);
  }

  .o5-timer.danger {
    color: var(--danger);
    animation: pulse-danger 0.8s ease infinite alternate;
  }

  @keyframes pulse-danger {
    from {
      opacity: 1;
    }

    to {
      opacity: 0.5;
    }
  }

  .o5-timer-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: var(--muted);
  }

  /* ── Score badge ── */
  .o5-score-badge {
    font-family: var(--font-head);
    font-size: 22px;
    letter-spacing: 1px;
    color: var(--accent2);
    background: rgba(61, 169, 252, 0.08);
    border: 1px solid rgba(61, 169, 252, 0.2);
    border-radius: var(--r-sm);
    padding: 8px 14px;
    line-height: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
  }

  .o5-score-badge span {
    font-size: 10px;
    font-family: var(--font-body);
    color: var(--muted);
    text-transform: uppercase;
    letter-spacing: 1px;
  }

  /* ── Map ── */
  #o5-map {
    width: 100%;
    height: 380px;
    border-radius: var(--radius);
    border: 1px solid var(--border);
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.5);
    position: relative;
    overflow: hidden;
  }

  /* Compass overlay on map */
  #o5-compass {
    position: absolute;
    bottom: 14px;
    right: 14px;
    z-index: 1000;
    width: 76px;
    height: 76px;
    pointer-events: none;
  }

  .compass-ring {
    width: 76px;
    height: 76px;
    border-radius: 50%;
    background: rgba(7, 17, 31, 0.88);
    border: 2px solid rgba(0, 229, 160, 0.35);
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.5), inset 0 0 12px rgba(0, 229, 160, 0.05);
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    transition: transform 0.3s ease;
  }

  .compass-needle {
    width: 4px;
    height: 32px;
    position: absolute;
    top: 50%;
    left: 50%;
    transform-origin: bottom center;
    transform: translateX(-50%) translateY(-100%);
    display: flex;
    flex-direction: column;
    align-items: center;
  }

  .needle-n {
    width: 0;
    height: 0;
    border-left: 5px solid transparent;
    border-right: 5px solid transparent;
    border-bottom: 20px solid var(--danger);
    margin-left: -3px;
  }

  .needle-s {
    width: 0;
    height: 0;
    border-left: 5px solid transparent;
    border-right: 5px solid transparent;
    border-top: 14px solid rgba(255, 255, 255, 0.3);
    margin-left: -3px;
  }

  .compass-center-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: white;
    position: absolute;
    z-index: 2;
  }

  .compass-label {
    position: absolute;
    font-family: var(--font-head);
    font-size: 10px;
    letter-spacing: 1px;
    color: var(--muted);
    line-height: 1;
  }

  .cl-n {
    top: 5px;
    left: 50%;
    transform: translateX(-50%);
    color: var(--danger);
  }

  .cl-s {
    bottom: 5px;
    left: 50%;
    transform: translateX(-50%);
  }

  .cl-e {
    right: 6px;
    top: 50%;
    transform: translateY(-50%);
  }

  .cl-w {
    left: 6px;
    top: 50%;
    transform: translateY(-50%);
  }

  /* ── Zone tabs ── */
  .o5-zone-tabs {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
  }

  .o5-zone-tab {
    padding: 7px 14px;
    border-radius: 20px;
    border: 1px solid var(--border);
    background: var(--surface);
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
    position: relative;
    user-select: none;
  }

  .o5-zone-tab:hover {
    border-color: rgba(61, 169, 252, 0.4);
    background: rgba(61, 169, 252, 0.07);
  }

  .o5-zone-tab.active {
    border-color: var(--accent2);
    background: rgba(61, 169, 252, 0.15);
    color: var(--accent2);
  }

  .o5-zone-tab.done {
    border-color: rgba(0, 229, 160, 0.4);
    background: rgba(0, 229, 160, 0.07);
  }

  .o5-zone-tab.done::after {
    content: '✓';
    margin-left: 5px;
    color: var(--accent);
    font-size: 11px;
  }

  /* ── Zone detail card ── */
  .o5-zone-card {
    display: none;
    gap: 14px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 16px;
    animation: fadeSlide 0.25s ease;
  }

  .o5-zone-card.visible {
    display: flex;
    flex-wrap: wrap;
  }

  @keyframes fadeSlide {
    from {
      opacity: 0;
      transform: translateY(6px);
    }

    to {
      opacity: 1;
      transform: translateY(0);
    }
  }

  .o5-zone-img-wrap {
    flex: 0 0 auto;
  }

  .o5-zone-img,
  .o5-img-skeleton {
    width: 150px;
    height: 112px;
    border-radius: var(--r-sm);
    display: block;
    margin: 0 auto;
  }

  .o5-zone-img {
    object-fit: cover;
    border: 2px solid rgba(0, 229, 160, 0.25);
    box-shadow: 0 4px 16px rgba(0, 0, 0, 0.4);
  }

  .o5-img-skeleton {
    background: linear-gradient(90deg, rgba(255, 255, 255, 0.04) 25%, rgba(255, 255, 255, 0.09) 50%, rgba(255, 255, 255, 0.04) 75%);
    background-size: 200% 100%;
    animation: skeleton-shimmer 1.4s ease infinite;
    border: 2px solid rgba(0, 229, 160, 0.15);
  }

  @media (max-width: 540px) {

    .o5-zone-img,
    .o5-img-skeleton {
      width: 100%;
      height: 140px;
    }
  }

  .o5-img-label {
    text-align: center;
    font-size: 11px;
    color: var(--muted);
    margin-top: 5px;
  }

  .o5-zone-body {
    flex: 1;
    min-width: 220px;
  }

  .o5-zone-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 12px;
    flex-wrap: wrap;
  }

  .o5-zone-num {
    font-family: var(--font-head);
    font-size: 20px;
    letter-spacing: 1px;
    color: var(--accent);
  }

  .o5-badge {
    padding: 3px 10px;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
  }

  .o5-badge.pending {
    background: rgba(255, 184, 0, 0.12);
    color: var(--warn);
    border: 1px solid rgba(255, 184, 0, 0.25);
  }

  .o5-badge.at-panel {
    background: rgba(0, 229, 160, 0.12);
    color: var(--accent);
    border: 1px solid rgba(0, 229, 160, 0.25);
  }

  .o5-badge.done {
    background: rgba(0, 229, 160, 0.18);
    color: var(--accent);
    border: 1px solid rgba(0, 229, 160, 0.35);
  }

  .o5-badge.wrong {
    background: rgba(255, 79, 79, 0.12);
    color: var(--danger);
    border: 1px solid rgba(255, 79, 79, 0.25);
  }

  .o5-coords {
    font-size: 11px;
    color: var(--muted);
    font-family: monospace;
  }

  /* Steps */
  .o5-steps {
    display: flex;
    flex-direction: column;
    gap: 8px;
  }

  .o5-step {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 12px;
    border-radius: var(--r-sm);
    background: rgba(255, 255, 255, 0.02);
    border: 1px solid var(--border);
    font-size: 13px;
    transition: all 0.2s;
  }

  .o5-step.active-step {
    border-color: rgba(61, 169, 252, 0.3);
    background: rgba(61, 169, 252, 0.06);
  }

  .o5-step.done-step {
    border-color: rgba(0, 229, 160, 0.3);
    background: rgba(0, 229, 160, 0.05);
    opacity: 0.8;
  }

  .o5-step-num {
    width: 22px;
    height: 22px;
    border-radius: 50%;
    background: var(--border);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    font-weight: 700;
    flex-shrink: 0;
  }

  .o5-step.done-step .o5-step-num {
    background: rgba(0, 229, 160, 0.2);
    color: var(--accent);
  }

  .o5-step.active-step .o5-step-num {
    background: rgba(61, 169, 252, 0.2);
    color: var(--accent2);
  }

  /* Buttons */
  .o5-btn {
    padding: 10px 16px;
    border-radius: var(--r-sm);
    border: 0;
    font-weight: 600;
    font-size: 14px;
    cursor: pointer;
    transition: all 0.18s;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }

  .o5-btn-primary {
    background: linear-gradient(90deg, #00c98a, #3da9fc);
    color: #04111e;
  }

  .o5-btn-primary:hover:not(:disabled) {
    filter: brightness(1.08);
    transform: translateY(-1px);
  }

  .o5-btn-ghost {
    background: transparent;
    border: 1px solid var(--border);
    color: var(--text);
  }

  .o5-btn-ghost:hover:not(:disabled) {
    border-color: rgba(61, 169, 252, 0.35);
    background: rgba(61, 169, 252, 0.07);
  }

  .o5-btn-warn {
    background: linear-gradient(90deg, #ff4f4f, #ff9100);
    color: white;
  }

  .o5-btn:disabled {
    opacity: 0.38;
    cursor: not-allowed;
    transform: none !important;
  }

  /* Directions */
  .o5-directions-card {
    background: rgba(0, 229, 160, 0.04);
    border: 1px solid rgba(0, 229, 160, 0.18);
    border-radius: var(--r-sm);
    padding: 14px;
    margin-top: 12px;
  }

  .o5-directions-title {
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: var(--accent);
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 6px;
  }

  .o5-directions-text {
    font-size: 14px;
    line-height: 1.7;
    white-space: pre-wrap;
    color: var(--text);
  }

  /* Answer input */
  .o5-answer-wrap {
    margin-top: 14px;
    padding: 14px;
    background: rgba(61, 169, 252, 0.04);
    border: 1px solid rgba(61, 169, 252, 0.15);
    border-radius: var(--r-sm);
  }

  .o5-answer-label {
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: var(--accent2);
    margin-bottom: 10px;
  }

  .o5-answer-row {
    display: flex;
    gap: 10px;
    align-items: stretch;
    flex-wrap: wrap;
  }

  .o5-input {
    flex: 1;
    min-width: 160px;
    padding: 10px 12px;
    border-radius: var(--r-sm);
    border: 1px solid var(--border);
    background: rgba(255, 255, 255, 0.03);
    color: var(--text);
    font-size: 14px;
    outline: none;
    transition: border-color 0.2s;
  }

  .o5-input:focus {
    border-color: rgba(61, 169, 252, 0.5);
  }

  .o5-input::placeholder {
    color: var(--muted);
  }

  .o5-input:disabled {
    opacity: 0.5;
  }

  /* Action bar */
  .o5-action-bar {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
    padding: 12px 0 2px;
  }

  /* Progress bar */
  .o5-progress-wrap {
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 12px 16px;
  }

  .o5-progress-label {
    display: flex;
    justify-content: space-between;
    font-size: 12px;
    color: var(--muted);
    margin-bottom: 8px;
  }

  .o5-progress-bar-bg {
    height: 6px;
    border-radius: 3px;
    background: rgba(255, 255, 255, 0.05);
    overflow: hidden;
  }

  .o5-progress-bar {
    height: 100%;
    border-radius: 3px;
    background: linear-gradient(90deg, #00c98a, #3da9fc);
    transition: width 0.4s ease;
  }

  /* Mobile */
  @media (max-width: 540px) {
    .o5-zone-img {
      width: 100%;
      height: 140px;
    }

    .o5-zone-img-wrap {
      width: 100%;
    }

    #o5-map {
      height: 300px;
    }
  }

  /* Geoloc banner */
  .o5-geoloc-banner {
    display: none;
    align-items: center;
    gap: 10px;
    padding: 10px 14px;
    border-radius: var(--r-sm);
    background: rgba(255, 184, 0, 0.08);
    border: 1px solid rgba(255, 184, 0, 0.22);
    font-size: 13px;
    color: var(--warn);
  }

  .o5-geoloc-banner.show {
    display: flex;
  }

  .o5-geoloc-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: var(--accent);
    flex-shrink: 0;
    box-shadow: 0 0 8px var(--accent);
    animation: blink-dot 1.4s ease infinite;
  }

  .o5-geoloc-dot.no-gps {
    background: var(--warn);
    box-shadow: 0 0 8px var(--warn);
    animation: none;
  }

  @keyframes blink-dot {

    0%,
    100% {
      opacity: 1;
    }

    50% {
      opacity: 0.3;
    }
  }

  /* Finish overlay */
  .o5-finish-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(7, 17, 31, 0.92);
    z-index: 9999;
    align-items: center;
    justify-content: center;
  }

  .o5-finish-overlay.show {
    display: flex;
  }

  .o5-finish-modal {
    background: #0d1e30;
    border: 1px solid rgba(0, 229, 160, 0.2);
    border-radius: 20px;
    padding: 32px 28px;
    max-width: 380px;
    width: 90%;
    text-align: center;
    animation: popIn 0.35s cubic-bezier(0.2, 1.4, 0.3, 1);
  }

  @keyframes popIn {
    from {
      transform: scale(0.7);
      opacity: 0;
    }

    to {
      transform: scale(1);
      opacity: 1;
    }
  }

  .o5-finish-title {
    font-family: var(--font-head);
    font-size: 38px;
    letter-spacing: 2px;
    color: var(--accent);
    margin-bottom: 6px;
  }

  .o5-finish-score {
    font-family: var(--font-head);
    font-size: 64px;
    letter-spacing: 2px;
    color: white;
    line-height: 1;
    margin: 12px 0;
  }

  .o5-finish-sub {
    font-size: 14px;
    color: var(--muted);
    margin-bottom: 20px;
  }

  .o5-finish-details {
    display: flex;
    flex-direction: column;
    gap: 6px;
    margin-bottom: 20px;
    text-align: left;
  }

  .o5-finish-row {
    display: flex;
    justify-content: space-between;
    font-size: 13px;
    padding: 6px 8px;
    border-radius: 6px;
    background: rgba(255, 255, 255, 0.02);
  }

  .o5-finish-row .correct {
    color: var(--accent);
    font-weight: 700;
  }

  .o5-finish-row .wrong {
    color: var(--danger);
  }

  /* ── Splash screen ── */
  #o5-splash {
    display: flex;
    justify-content: center;
    padding: 10px 0 6px;
  }

  .o5-splash-inner {
    display: flex;
    flex-direction: column;
    align-items: center;
    max-width: 480px;
    width: 100%;
    text-align: center;
  }

  .o5-splash-rules {
    display: flex;
    flex-direction: column;
    gap: 10px;
    width: 100%;
    text-align: left;
  }

  .o5-rule-item {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 12px 14px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--r-sm);
  }

  .o5-rule-icon {
    font-size: 22px;
    flex-shrink: 0;
    line-height: 1.3;
  }

  .o5-rule-title {
    font-weight: 700;
    font-size: 14px;
    margin-bottom: 2px;
  }

  .o5-rule-desc {
    font-size: 13px;
    color: var(--muted);
    line-height: 1.5;
  }

  @keyframes o5FadeIn {
    from {
      opacity: 0;
      transform: translateY(10px)
    }

    to {
      opacity: 1;
      transform: translateY(0)
    }
  }

  #o5-game-content.revealed {
    animation: o5FadeIn 0.35s ease forwards;
  }

  /* ── Reveal directions button — prominent ── */
  .o5-btn-reveal {
    width: 100%;
    justify-content: center;
    padding: 16px 20px;
    font-size: 14px;
    font-weight: 700;
    background: linear-gradient(90deg, #ff9100, #ffb800);
    color: #1a0a00;
    border-radius: var(--radius);
    box-shadow: 0 4px 20px rgba(255, 184, 0, 0.35), 0 0 0 0 rgba(255, 184, 0, 0.5);
    animation: pulse-reveal 1.8s ease infinite;
    letter-spacing: 0.3px;
    position: relative;
    overflow: hidden;
  }

  .o5-btn-reveal::before {
    content: '';
    position: absolute;
    inset: 0;
    background: linear-gradient(90deg, transparent 0%, rgba(255, 255, 255, 0.15) 50%, transparent 100%);
    transform: translateX(-100%);
    animation: shimmer-reveal 2.2s ease infinite;
  }

  @keyframes shimmer-reveal {
    0% {
      transform: translateX(-100%);
    }

    60% {
      transform: translateX(100%);
    }

    100% {
      transform: translateX(100%);
    }
  }

  @keyframes pulse-reveal {

    0%,
    100% {
      box-shadow: 0 4px 20px rgba(255, 184, 0, 0.35), 0 0 0 0 rgba(255, 184, 0, 0.5);
    }

    50% {
      box-shadow: 0 4px 28px rgba(255, 184, 0, 0.55), 0 0 0 8px rgba(255, 184, 0, 0);
    }
  }

  .o5-btn-reveal:hover:not(:disabled) {
    filter: brightness(1.1);
    transform: translateY(-2px);
    animation: none;
  }

  .o5-btn-reveal:disabled {
    opacity: 0.4;
    animation: none;
    cursor: not-allowed;
  }

  .reveal-arrow {
    display: inline-block;
    animation: bounce-right 1s ease infinite;
    margin-right: 2px;
  }

  @keyframes bounce-right {

    0%,
    100% {
      transform: translateX(0)
    }

    50% {
      transform: translateX(4px)
    }
  }

  /* ── Answer feedback ── */
  .o5-feedback-wrong {
    background: rgba(255, 79, 79, 0.12);
    border: 1px solid rgba(255, 79, 79, 0.3);
    color: #ff7a7a;
  }

  .o5-feedback-correct {
    background: rgba(0, 229, 160, 0.12);
    border: 1px solid rgba(0, 229, 160, 0.3);
    color: var(--accent);
  }

  .o5-input.input-wrong {
    border-color: rgba(255, 79, 79, 0.5);
    animation: shake 0.35s ease;
  }

  .o5-input.input-correct {
    border-color: rgba(0, 229, 160, 0.5);
  }

  @keyframes shake {

    0%,
    100% {
      transform: translateX(0)
    }

    20% {
      transform: translateX(-6px)
    }

    40% {
      transform: translateX(6px)
    }

    60% {
      transform: translateX(-4px)
    }

    80% {
      transform: translateX(4px)
    }
  }

  @keyframes skeleton-shimmer {
    0% {
      background-position: 200% 0;
    }

    100% {
      background-position: -200% 0;
    }
  }
</style>

<!-- Leaflet JS -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<div id="o5-wrap">

  <!-- ══════════ ÉCRAN D'ACCUEIL (visible avant démarrage) ══════════ -->
  <div id="o5-splash">
    <div class="o5-splash-inner">
      <div class="o5-title" style="font-size:36px;margin-bottom:6px">Course d'Orientation</div>
      <div class="o5-subtitle" style="font-size:15px;margin-bottom:28px">Trouve les <?php echo count($zones); ?> zones cachés, suis les directions et découvre les objets secrets.</div>

      <div class="o5-splash-rules">
        <div class="o5-rule-item">
          <div class="o5-rule-icon">🗺️</div>
          <div>
            <div class="o5-rule-title">Explore les zones</div>
            <div class="o5-rule-desc"><?php echo count($zones); ?> zones sont indiquées sur la carte. Chacune contient un objet à trouver.</div>
          </div>
        </div>
        <div class="o5-rule-item">
          <div class="o5-rule-icon">🧭</div>
          <div>
            <div class="o5-rule-title">Suis les directions</div>
            <div class="o5-rule-desc">Depuis la zone ou l'image a été prise, suis les instructions (ex : 5 pas vers le Nord) pour trouver l'objet caché.</div>
          </div>
        </div>
        <div class="o5-rule-item">
          <div class="o5-rule-icon">⏱️</div>
          <div>
            <div class="o5-rule-title">35 minutes</div>
            <div class="o5-rule-desc">Le chrono démarre dès que tu appuies sur Démarrer. Trouve le maximum d'objets !</div>
          </div>
        </div>
        <div class="o5-rule-item">
          <div class="o5-rule-icon">🏆</div>
          <div>
            <div class="o5-rule-title">+5 pts par objet</div>
            <div class="o5-rule-desc">Chaque bonne réponse rapporte 5 points. Score max : <?php echo count($zones) * 5; ?> points.</div>
          </div>
        </div>
      </div>

      <button class="o5-btn o5-btn-primary" id="o5-start-btn" style="font-size:18px;padding:16px 40px;margin-top:28px;width:100%;max-width:320px;justify-content:center">
        ▶ Démarrer la course
      </button>
      <div style="font-size:12px;color:var(--muted);margin-top:10px;text-align:center">Autorise la géolocalisation pour voir ta position sur la carte.</div>
    </div>
  </div>

  <!-- ══════════ CONTENU DE JEU (caché jusqu'au démarrage) ══════════ -->
  <div id="o5-game-content" style="display:none;flex-direction:column;gap:14px">

    <!-- Top bar -->
    <div class="o5-topbar">
      <div>
        <div class="o5-title">Course d'Orientation</div>
        <div class="o5-subtitle">Trouve les 5 zones cachés, suis les directions, trouve l'objet caché.</div>
      </div>
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
        <div class="o5-score-badge">
          <span>Score</span>
          <div id="o5-score-display">0 pts</div>
        </div>
        <div class="o5-timer-wrap">
          <div>
            <div class="o5-timer-label">Temps</div>
            <div class="o5-timer" id="o5-timer">35:00</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Geoloc status -->
    <div class="o5-geoloc-banner" id="o5-geoloc-banner">
      <div class="o5-geoloc-dot no-gps" id="o5-geoloc-dot"></div>
      <span id="o5-geoloc-text">Géolocalisation non disponible — ta position ne sera pas affichée sur la carte.</span>
    </div>

    <!-- Progress -->
    <div class="o5-progress-wrap">
      <div class="o5-progress-label">
        <span>Progression</span>
        <span id="o5-progress-text">0 / <?php echo count($zones); ?> zones</span>
      </div>
      <div class="o5-progress-bar-bg">
        <div class="o5-progress-bar" id="o5-progress-bar" style="width:0%"></div>
      </div>
    </div>

    <!-- Map -->
    <div style="position:relative">
      <div id="o5-map"></div>
      <div id="o5-compass">
        <div class="compass-ring" id="o5-compass-ring">
          <span class="compass-label cl-n">N</span>
          <span class="compass-label cl-s">S</span>
          <span class="compass-label cl-e">E</span>
          <span class="compass-label cl-w">O</span>
          <div class="compass-needle" id="o5-needle">
            <div class="needle-n"></div>
            <div class="needle-s"></div>
          </div>
          <div class="compass-center-dot"></div>
        </div>
        <div id="o5-compass-deg" style="
  text-align:center;
  margin-top:5px;
  font-family:var(--font-head);
  font-size:13px;
  letter-spacing:1px;
  color:var(--accent);
  line-height:1.2;
  background: rgba(7, 17, 31, 0.82);
  border: 1px solid rgba(0, 229, 160, 0.2);
  border-radius: 6px;
  padding: 3px 7px;
  backdrop-filter: blur(4px);
  box-shadow: 0 2px 8px rgba(0,0,0,0.5);
">—</div>
      </div>
    </div>

    <!-- Zone tabs -->
    <div class="o5-zone-tabs" id="o5-zone-tabs"></div>

    <!-- Zone detail -->
    <div class="o5-zone-card" id="o5-zone-card">
      <div class="o5-zone-img-wrap">
        <img class="o5-zone-img" id="o5-zone-img" src="" alt="Zone">
        <div class="o5-img-label">📍 Trouve cette zone</div>
      </div>
      <div class="o5-zone-body">
        <div class="o5-zone-header">
          <div class="o5-zone-num" id="o5-zone-num">Zone —</div>
          <div class="o5-badge pending" id="o5-zone-badge">À trouver</div>
          <div class="o5-coords" id="o5-zone-coords"></div>
        </div>

        <!-- Steps -->
        <div class="o5-steps">
          <div class="o5-step" id="o5-step1">
            <div class="o5-step-num">1</div>
            <div>Approche-toi de la zone colorée (~25m)</div>
          </div>
          <div class="o5-step" id="o5-step2">
            <div class="o5-step-num">2</div>
            <div>Valide que tu es dans la zone, puis affiche les directions</div>
          </div>
          <div class="o5-step" id="o5-step3">
            <div class="o5-step-num">3</div>
            <div>Suis les directions et entre le nom de l'objet trouvé</div>
          </div>
        </div>

        <!-- Action buttons -->
        <div class="o5-action-bar">
          <button class="o5-btn o5-btn-primary" id="o5-at-panel-btn">📍 Je suis dans la zone</button>
        </div>
        <!-- Reveal directions — prominent call-to-action, shown once panel is found -->
        <div id="o5-reveal-wrap" style="display:none;margin-top:12px">
          <button class="o5-btn o5-btn-reveal" id="o5-reveal-btn">
            <span class="reveal-arrow">➜</span>
            🗺️ Afficher les directions <br>
            depuis la zone
          </button>
          <div style="font-size:12px;color:var(--accent);margin-top:6px;text-align:center;font-weight:600">
            ↑ Appuie ici pour savoir où aller !
          </div>
        </div>

        <!-- Directions (hidden until unlocked) -->
        <div class="o5-directions-card" id="o5-directions-card" style="display:none">
          <div class="o5-directions-title">🧭 Directions depuis la zone</div>
          <div class="o5-directions-text" id="o5-directions-text"></div>
        </div>

        <!-- Answer (hidden until directions revealed) -->
        <div class="o5-answer-wrap" id="o5-answer-wrap" style="display:none">
          <div class="o5-answer-label">🔍 Quel est l'objet trouvé ? <span style="color:var(--muted);font-size:11px;font-weight:400">(tentatives illimitées — +5 pts)</span></div>
          <div class="o5-answer-row">
            <input class="o5-input" id="o5-answer-input" type="text" placeholder="Ex: fontaine, arbre, cuillère…" autocomplete="off">
            <button class="o5-btn o5-btn-primary" id="o5-submit-btn">Valider</button>
          </div>
          <div id="o5-answer-feedback" style="display:none;margin-top:10px;padding:10px 14px;border-radius:8px;font-size:14px;font-weight:600"></div>
          <div id="o5-attempt-count" style="font-size:11px;color:var(--muted);margin-top:6px"></div>
        </div>

      </div>
    </div>

    <!-- Finish button -->
    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
      <button class="o5-btn o5-btn-warn" id="o5-finish-btn">⏹ Terminer</button>
      <div style="font-size:12px;color:var(--muted)">Appuie ici quand tu as fini ou si tu veux arrêter.</div>
    </div>

  </div><!-- /o5-game-content -->

</div>

<!-- Finish overlay -->
<div class="o5-finish-overlay" id="o5-finish-overlay">
  <div class="o5-finish-modal">
    <div class="o5-finish-title">Résultats</div>
    <div class="o5-finish-score" id="o5-finish-score">0</div>
    <div class="o5-finish-sub" id="o5-finish-sub">pts sur <?php echo count($zones) * 5; ?></div>
    <div class="o5-finish-details" id="o5-finish-details"></div>
    <div style="font-size:13px;color:var(--muted)">Envoi en cours…</div>
  </div>
</div>

<script>
  (function() {
    const zones = <?php echo json_encode($jsZones, JSON_UNESCAPED_UNICODE); ?>;
    const miniId = <?php echo intval($mini_id); ?>;
    const gameId = <?php echo ($game_id !== null ? intval($game_id) : 'null'); ?>;
    const csrf = <?php echo json_encode($csrf); ?>;

    // ── State ──
    let map, userMarker = null,
      watchId = null;
    const zoneCircles = {};
    let currentZoneIdx = 0;
    let started = false,
      finished = false;
    let startTs = null,
      timerInterval = null;
    const TOTAL_SECS = 35 * 60;
    let remainingSecs = TOTAL_SECS;
    let hasRealGps = false; // true only after real GPS fix received

    // per zone: { panel_found, directions_shown, answer_text, correct, expected }
    const answers = {};

    // ── Helpers ──
    function toRad(v) {
      return v * Math.PI / 180;
    }

    function distMeters(lat1, lng1, lat2, lng2) {
      const R = 6371000,
        dLat = toRad(lat2 - lat1),
        dLon = toRad(lng2 - lng1);
      const a = Math.sin(dLat / 2) ** 2 + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLon / 2) ** 2;
      return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function formatTime(s) {
      s = Math.max(0, s);
      return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
    }

    function norm(s) {
      if (!s) return '';
      return s.toString().toLowerCase()
        .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9\s]/g, '').replace(/\s+/g, ' ').trim();
    }

    function liveScore() {
      return zones.reduce((acc, z) => {
        return acc + ((answers[z.zone_num]?.correct === true) ? 5 : 0);
      }, 0);
    }

    function completedCount() {
      return zones.filter(z => answers[z.zone_num]?.correct === true).length;
    }

    // ── DOM refs ──
    const timerEl = document.getElementById('o5-timer');
    const scoreEl = document.getElementById('o5-score-display');
    const progressBar = document.getElementById('o5-progress-bar');
    const progressText = document.getElementById('o5-progress-text');
    const startBtn = document.getElementById('o5-start-btn');
    const finishBtn = document.getElementById('o5-finish-btn');
    const zoneTabsEl = document.getElementById('o5-zone-tabs');
    const zoneCard = document.getElementById('o5-zone-card');
    const zoneNumEl = document.getElementById('o5-zone-num');
    const zoneBadgeEl = document.getElementById('o5-zone-badge');
    const zoneCoordsEl = document.getElementById('o5-zone-coords');
    const zoneImgEl = document.getElementById('o5-zone-img');
    const atPanelBtn = document.getElementById('o5-at-panel-btn');
    const revealBtn = document.getElementById('o5-reveal-btn');
    const dirCard = document.getElementById('o5-directions-card');
    const dirText = document.getElementById('o5-directions-text');
    const answerWrap = document.getElementById('o5-answer-wrap');
    const answerInput = document.getElementById('o5-answer-input');
    const submitBtn = document.getElementById('o5-submit-btn');
    const geolocBanner = document.getElementById('o5-geoloc-banner');
    const geolocDot = document.getElementById('o5-geoloc-dot');
    const geolocText = document.getElementById('o5-geoloc-text');
    const step1 = document.getElementById('o5-step1');
    const step2 = document.getElementById('o5-step2');
    const step3 = document.getElementById('o5-step3');
    const finishOverlay = document.getElementById('o5-finish-overlay');
    const finishScoreEl = document.getElementById('o5-finish-score');
    const finishSubEl = document.getElementById('o5-finish-sub');
    const finishDetails = document.getElementById('o5-finish-details');
    const needleEl = document.getElementById('o5-needle');

    // Zone colors
    const COLORS = ['#ff6b6b', '#ffd166', '#8ac926', '#4cc0ff', '#b197fc'];

    // ── Map init ──
    function initMap() {
      const cLat = zones[0]?.lat ?? 48.8566;
      const cLng = zones[0]?.lng ?? 2.3522;
      map = L.map('o5-map', {
        zoomControl: true
      }).setView([cLat, cLng], 17);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '© OSM'
      }).addTo(map);

      zones.forEach((z, i) => {
        const col = COLORS[i % COLORS.length];
        const circle = L.circle([z.lat, z.lng], {
          color: col,
          fillColor: col,
          fillOpacity: 0.18,
          radius: 30,
          weight: 2
        }).addTo(map);
        const marker = L.circleMarker([z.lat, z.lng], {
          radius: 7,
          fillColor: col,
          color: '#fff',
          weight: 2,
          fillOpacity: 1
        }).addTo(map);
        marker.bindTooltip('Zone ' + z.zone_num, {
          permanent: false,
          direction: 'top'
        });
        circle.on('click', () => selectZone(i));
        marker.on('click', () => selectZone(i));
        zoneCircles[z.zone_num] = {
          circle,
          marker,
          color: col
        };
      });
    }

    function updateZoneCircleState(zoneNum) {
      const zc = zoneCircles[zoneNum];
      if (!zc) return;
      const a = answers[zoneNum];
      if (a?.correct === true) {
        zc.circle.setStyle({
          color: '#00e5a0',
          fillColor: '#00e5a0',
          fillOpacity: 0.3,
          weight: 3
        });
        zc.marker.setStyle({
          fillColor: '#00e5a0',
          color: '#00e5a0'
        });
      } else if (a?.answer_text != null) {
        zc.circle.setStyle({
          color: '#ffd166',
          fillColor: '#ffd166',
          fillOpacity: 0.25,
          weight: 2
        });
      }
    }

    // ── GPS ──
    function initGeoloc() {
      if (!navigator.geolocation) {
        showGeoBanner('⚠️ Géolocalisation non supportée par ce navigateur.', false);
        return;
      }
      // First fix — don't center map automatically, just place marker
      navigator.geolocation.getCurrentPosition(pos => {
        const lat = pos.coords.latitude,
          lng = pos.coords.longitude;
        hasRealGps = true;
        if (!userMarker) {
          userMarker = L.marker([lat, lng], {
            title: 'Ta position',
            icon: L.divIcon({
              className: '',
              html: '<div style="width:14px;height:14px;border-radius:50%;background:#00e5a0;border:2px solid white;box-shadow:0 0 8px #00e5a0"></div>',
              iconSize: [14, 14],
              iconAnchor: [7, 7]
            })
          }).addTo(map);
        }
        userMarker.setLatLng([lat, lng]);
        map.setView([lat, lng], 17);
        showGeoBanner('📍 GPS actif — position en temps réel.', true);
        // ✅ CORRIGÉ : Démarrer le suivi en temps réel APRÈS avoir reçu la première position
        startGeoWatch();
      }, err => {
        showGeoBanner('⚠️ Géolocalisation refusée ou indisponible — ta position ne sera pas affichée.', false);
      }, {
        enableHighAccuracy: true,
        timeout: 12000,
        maximumAge: 5000
      });
    }

    function startGeoWatch() {
      if (!navigator.geolocation || !hasRealGps) return;
      watchId = navigator.geolocation.watchPosition(pos => {
        const lat = pos.coords.latitude,
          lng = pos.coords.longitude;
        if (userMarker) userMarker.setLatLng([lat, lng]);
        // Do NOT re-center map — let user pan freely
      }, () => {}, {
        enableHighAccuracy: true,
        maximumAge: 2000,
        timeout: 10000
      });
    }

    function showGeoBanner(msg, active) {
      geolocBanner.classList.add('show');
      geolocText.textContent = msg;
      geolocDot.classList.toggle('no-gps', !active);
    }

    // ── Compass (version corrigée) ──
    let compassAlpha = null;

    function getCardinal(deg) {
      const dirs = ['N', 'NE', 'E', 'SE', 'S', 'SO', 'O', 'NO'];
      return dirs[Math.round(deg / 45) % 8];
    }

    function initCompass() {
      // 1. deviceorientationabsolute → Android/Chrome (cap magnétique absolu)
      if ('ondeviceorientationabsolute' in window) {
        window.addEventListener('deviceorientationabsolute', onOrientation, true);
        return;
      }

      // 2. webkitCompassHeading → iOS Safari
      const tryListen = () => {
        window.addEventListener('deviceorientation', ev => {
          if (ev.webkitCompassHeading != null) {
            onOrientation(ev); // iOS: cap absolu dispo
          } else if (ev.absolute && ev.alpha != null) {
            onOrientation(ev); // Fallback absolu
          }
          // Si ni l'un ni l'autre → on n'affiche rien (pas de rotation erratique)
        }, true);
      };

      window._o5CompassListen = tryListen;

      // iOS nécessite une permission explicite
      if (typeof DeviceOrientationEvent?.requestPermission === 'function') {
        // Déclenché dans requestCompassPermission() au clic sur Démarrer
      } else {
        tryListen();
      }
    }

    function onOrientation(ev) {
      let heading = null;

      if (ev.webkitCompassHeading != null) {
        heading = ev.webkitCompassHeading;
      } else if (ev.alpha != null) {
        heading = (360 - ev.alpha) % 360;
      }

      if (heading == null) return;

      // Lissage
      if (compassAlpha === null) {
        compassAlpha = heading;
      } else {
        let diff = heading - compassAlpha;
        if (diff > 180) diff -= 360;
        if (diff < -180) diff += 360;
        compassAlpha += diff * 0.25;
        compassAlpha = (compassAlpha + 360) % 360;
      }

      // ✅ CORRIGÉ : rotate(+heading) → l'aiguille pointe dans la direction regardée
      // E/O sont donc corrects (E à droite = tu regardes Est = aiguille à droite)
      needleEl.style.transform =
        `translateX(-50%) translateY(-100%) rotate(${compassAlpha}deg)`;

      // ✅ Affichage degrés + cardinal
      const degEl = document.getElementById('o5-compass-deg');
      if (degEl) {
        const rounded = Math.round(compassAlpha);
        degEl.textContent = rounded + '° ' + getCardinal(rounded);
      }
    }

    function requestCompassPermission() {
      if (typeof DeviceOrientationEvent?.requestPermission === 'function') {
        DeviceOrientationEvent.requestPermission()
          .then(res => {
            if (res === 'granted' && window._o5CompassListen) {
              window._o5CompassListen();
            }
          })
          .catch(() => {});
      }
    }

    // ── Zone tabs ──
    function buildZoneTabs() {
      zoneTabsEl.innerHTML = '';
      zones.forEach((z, i) => {
        const btn = document.createElement('button');
        btn.className = 'o5-zone-tab';
        btn.id = 'o5-tab-' + z.zone_num;
        btn.textContent = 'Zone ' + z.zone_num;
        btn.addEventListener('click', () => selectZone(i));
        zoneTabsEl.appendChild(btn);
      });
    }

    function updateTabs() {
      zones.forEach((z, i) => {
        const tab = document.getElementById('o5-tab-' + z.zone_num);
        if (!tab) return;
        tab.className = 'o5-zone-tab' + (i === currentZoneIdx ? ' active' : '') + (answers[z.zone_num]?.answer_text != null ? ' done' : '');
      });
    }

    // ── Select zone ──
    function selectZone(idx) {
      currentZoneIdx = idx;
      const z = zones[idx];
      zoneCard.classList.add('visible');
      zoneNumEl.textContent = 'Zone ' + z.zone_num;
      zoneCoordsEl.textContent = z.lat.toFixed(6) + ', ' + z.lng.toFixed(6);

      // ── Gestion image : vide immédiatement, skeleton pendant chargement ──
      zoneImgEl.src = '';
      zoneImgEl.style.opacity = '0';
      zoneImgEl.style.display = 'none';
      zoneImgEl.style.transition = 'opacity 0.3s ease';
      const imgWrap = zoneImgEl.parentElement;

      // Retire l'ancien skeleton s'il existe
      const oldSkeleton = imgWrap.querySelector('.o5-img-skeleton');
      if (oldSkeleton) oldSkeleton.remove();

      if (z.image) {
        // Injecte un skeleton placeholder
        const skeleton = document.createElement('div');
        skeleton.className = 'o5-img-skeleton';
        skeleton.style.cssText = `
      width:150px; height:112px; border-radius:8px;
      background: linear-gradient(90deg, rgba(255,255,255,0.04) 25%, rgba(255,255,255,0.09) 50%, rgba(255,255,255,0.04) 75%);
      background-size: 200% 100%;
      animation: skeleton-shimmer 1.4s ease infinite;
      border: 2px solid rgba(0,229,160,0.15);
    `;
        imgWrap.insertBefore(skeleton, zoneImgEl);

        // Charge la nouvelle image
        const tmp = new Image();
        tmp.onload = () => {
          skeleton.remove();
          zoneImgEl.src = z.image;
          zoneImgEl.style.display = 'block';
          zoneImgEl.style.opacity = '1';
        };
        tmp.onerror = () => {
          skeleton.remove();
          zoneImgEl.style.display = 'block';
          zoneImgEl.style.opacity = '0.3';
        };
        tmp.src = z.image;
      }

      zoneImgEl.alt = 'Zone ' + z.zone_num;
      if (map) map.panTo([z.lat, z.lng]);
      renderZoneState(z);
      updateTabs();
    }

    function renderZoneState(z) {
      const a = answers[z.zone_num] || {};
      const panelFound = !!a.panel_found;
      const dirShown = !!a.directions_shown;
      const answered = a.answer_text != null;

      // Badge
      let badgeCls = 'o5-badge ',
        badgeTxt = '';
      if (a.correct === true) {
        badgeCls += 'done';
        badgeTxt = '✓ Réussi';
      } else if (answered) {
        badgeCls += 'wrong';
        badgeTxt = 'Répondu';
      } else if (dirShown) {
        badgeCls += 'at-panel';
        badgeTxt = '📍 Directions';
      } else if (panelFound) {
        badgeCls += 'at-panel';
        badgeTxt = '✓ Zone trouvée';
      } else {
        badgeCls += 'pending';
        badgeTxt = 'À trouver';
      }
      zoneBadgeEl.className = badgeCls;
      zoneBadgeEl.textContent = badgeTxt;

      // Steps visual
      step1.className = 'o5-step' + (panelFound ? ' done-step' : ' active-step');
      step2.className = 'o5-step' + (dirShown ? ' done-step' : panelFound ? ' active-step' : '');
      step3.className = 'o5-step' + (answered ? ' done-step' : dirShown ? ' active-step' : '');

      // Buttons
      atPanelBtn.disabled = !started || panelFound;

      // Reveal wrap: show prominently once panel found, hide once directions shown
      const revealWrap = document.getElementById('o5-reveal-wrap');
      if (revealWrap) {
        revealWrap.style.display = (panelFound && !dirShown) ? 'block' : 'none';
      }
      revealBtn.disabled = !panelFound || dirShown;

      // Directions
      if (dirShown) {
        dirCard.style.display = 'block';
        dirText.textContent = z.directions || '(Aucune direction fournie)';
      } else {
        dirCard.style.display = 'none';
      }

      // Answer
      if (dirShown) {
        answerWrap.style.display = 'block';
        const isCorrect = a.correct === true;
        answerInput.value = '';
        answerInput.disabled = isCorrect;
        answerInput.className = 'o5-input' + (isCorrect ? ' input-correct' : '');
        submitBtn.disabled = isCorrect;
        // Show attempt count
        const attemptCountEl = document.getElementById('o5-attempt-count');
        if (attemptCountEl) {
          const tries = a.attempts || 0;
          attemptCountEl.textContent = tries > 0 ? tries + ' tentative' + (tries > 1 ? 's' : '') : '';
        }
        // Restore feedback if already answered
        const fbEl = document.getElementById('o5-answer-feedback');
        if (fbEl) {
          if (isCorrect) {
            fbEl.style.display = 'block';
            fbEl.className = 'o5-feedback-correct';
            fbEl.textContent = '✓ Bonne réponse ! +5 points 🎉';
          } else {
            fbEl.style.display = 'none';
            fbEl.textContent = '';
          }
        }
      } else {
        answerWrap.style.display = 'none';
      }
    }

    // ── Timer ──
    function startTimer() {
      timerInterval = setInterval(() => {
        if (finished) return;
        remainingSecs--;
        timerEl.textContent = formatTime(remainingSecs);
        if (remainingSecs <= 300 && remainingSecs > 60) timerEl.className = 'o5-timer warn';
        if (remainingSecs <= 60) timerEl.className = 'o5-timer danger';
        if (remainingSecs <= 0) {
          clearInterval(timerInterval);
          finalizeAndSend(true);
        }
      }, 1000);
    }

    // ── Game start ──
    startBtn.addEventListener('click', () => {
      if (started) return;
      started = true;
      startTs = Date.now();

      // Hide splash, show game content
      document.getElementById('o5-splash').style.display = 'none';
      const gameContent = document.getElementById('o5-game-content');
      gameContent.style.display = 'flex';
      gameContent.classList.add('revealed');

      // Init map now (div is visible = correct dimensions)
      initMap();
      buildZoneTabs();
      updateScoreAndProgress();
      if (zones.length > 0) selectZone(0);

      startBtn.disabled = true;
      atPanelBtn.disabled = false;
      startTimer();
      requestCompassPermission();
      initCompass();
      initGeoloc();
    });

    // ── At panel ──
    atPanelBtn.addEventListener('click', () => {
      const z = zones[currentZoneIdx];
      if (!z) return;

      // If no real GPS, allow override with confirmation
      if (!hasRealGps || !userMarker) {
        if (!confirm('Géolocalisation indisponible.\nConfirme manuellement que tu es bien dans la zone ' + z.zone_num + ' ?')) return;
        markPanelFound(z);
        return;
      }
      const ll = userMarker.getLatLng();
      const d = distMeters(ll.lat, ll.lng, z.lat, z.lng);
      if (d > 45) {
        alert('Tu n\'es pas assez proche de la zone.\nDistance actuelle : ' + Math.round(d) + 'm\nApproche-toi à moins de 45m.');
        return;
      }
      markPanelFound(z);
    });

    function markPanelFound(z) {
      answers[z.zone_num] = answers[z.zone_num] || {};
      answers[z.zone_num].panel_found = true;
      answers[z.zone_num].expected = z.object_name || null;
      renderZoneState(z);
      updateTabs();
    }

    // ── Reveal directions ──
    revealBtn.addEventListener('click', () => {
      const z = zones[currentZoneIdx];
      if (!z || !answers[z.zone_num]?.panel_found) return;
      answers[z.zone_num].directions_shown = true;
      renderZoneState(z);
      updateTabs();
    });

    // ── Submit answer (unlimited attempts) ──
    submitBtn.addEventListener('click', submitAnswer);
    answerInput.addEventListener('keydown', e => {
      if (e.key === 'Enter') submitAnswer();
    });

    function submitAnswer() {
      const z = zones[currentZoneIdx];
      if (!z) return;
      const val = (answerInput.value || '').trim();
      if (val === '') return; // silently ignore empty

      const expected = norm(z.object_name || '');
      const given = norm(val);
      const correct = expected !== '' && given !== '' && expected === given;

      answers[z.zone_num] = answers[z.zone_num] || {};
      const a = answers[z.zone_num];
      a.panel_found = !!a.panel_found;
      a.directions_shown = !!a.directions_shown;
      a.expected = z.object_name || null;
      a.attempts = (a.attempts || 0) + 1;

      const fbEl = document.getElementById('o5-answer-feedback');
      const attemptCountEl = document.getElementById('o5-attempt-count');

      if (correct) {
        // ✅ Lock in the correct answer
        a.answer_text = val;
        a.correct = true;

        answerInput.disabled = true;
        answerInput.className = 'o5-input input-correct';
        submitBtn.disabled = true;

        if (fbEl) {
          fbEl.style.display = 'block';
          fbEl.className = 'o5-feedback-correct';
          fbEl.textContent = '✓ Bonne réponse ! +5 points 🎉';
        }
        if (attemptCountEl) {
          attemptCountEl.textContent = a.attempts + ' tentative' + (a.attempts > 1 ? 's' : '');
        }

        updateZoneCircleState(z.zone_num);
        updateTabs();
        updateScoreAndProgress();
        // Badge update
        const badgeEl = document.getElementById('o5-zone-badge');
        if (badgeEl) {
          badgeEl.className = 'o5-badge done';
          badgeEl.textContent = '✓ Réussi';
        }

        // Auto-advance after short delay
        const nextIdx = findNextUnfinishedZone();
        if (nextIdx !== null) {
          setTimeout(() => selectZone(nextIdx), 1400);
        } else {
          setTimeout(() => {
            if (!finished && confirm('Toutes les zones ont été répondues. Terminer maintenant ?')) finalizeAndSend(false);
          }, 1400);
        }

      } else {
        // ❌ Wrong — shake input, show error, keep input open
        answerInput.value = '';
        answerInput.className = 'o5-input input-wrong';
        setTimeout(() => {
          answerInput.className = 'o5-input';
          answerInput.focus();
        }, 400);

        if (fbEl) {
          fbEl.style.display = 'block';
          fbEl.className = 'o5-feedback-wrong';
          fbEl.textContent = '✗ Ce n\'est pas ça… Regarde bien les directions et réessaie !';
        }
        if (attemptCountEl) {
          attemptCountEl.textContent = a.attempts + ' tentative' + (a.attempts > 1 ? 's' : '');
        }
      }
    }

    function findNextUnfinishedZone() {
      for (let i = 0; i < zones.length; i++) {
        if (answers[zones[i].zone_num]?.correct !== true) return i;
      }
      return null;
    }

    function showFeedback(msg, success) {
      const div = document.createElement('div');
      div.style.cssText = `position:fixed;bottom:24px;left:50%;transform:translateX(-50%);
      padding:12px 22px;border-radius:10px;font-weight:600;font-size:14px;z-index:9998;
      background:${success?'rgba(0,229,160,0.9)':'rgba(255,255,255,0.1)'};
      color:${success?'#04111e':'#deeaf8'};
      backdrop-filter:blur(8px);
      box-shadow:0 4px 20px rgba(0,0,0,0.4);
      animation:slideUp 0.3s ease;`;
      div.textContent = msg;
      document.body.appendChild(div);
      setTimeout(() => div.remove(), 2200);
    }

    function updateScoreAndProgress() {
      const sc = liveScore();
      const done = completedCount();
      scoreEl.textContent = sc + ' pts';
      progressText.textContent = done + ' / ' + zones.length + ' zones';
      progressBar.style.width = (done / zones.length * 100).toFixed(1) + '%';
    }

    // ── Finish ──
    finishBtn.addEventListener('click', () => {
      if (!confirm('Terminer le mini-jeu et envoyer les résultats ?')) return;
      finalizeAndSend(false);
    });

    function finalizeAndSend(auto) {
      if (finished) return; // guard against double call
      finished = true;
      if (timerInterval) clearInterval(timerInterval);
      if (watchId != null && navigator.geolocation) try {
        navigator.geolocation.clearWatch(watchId);
      } catch (e) {}

      const score = liveScore();
      const elapsed = startTs ? Math.floor((Date.now() - startTs) / 1000) : (TOTAL_SECS - remainingSecs);
      const details = zones.map(z => {
        const a = answers[z.zone_num] || {};
        return {
          zone_num: z.zone_num,
          panel_found: !!a.panel_found,
          directions_shown: !!a.directions_shown,
          answer: a.answer_text || null,
          expected: a.expected || null,
          correct: !!a.correct,
          attempts: a.attempts || 0,
          points: a.correct ? 5 : 0
        };
      });

      // Show finish modal
      finishScoreEl.textContent = score;
      finishSubEl.textContent = 'pts sur ' + (zones.length * 5) + ' — ' + (auto ? 'Temps écoulé ⏰' : 'Terminé ✓');
      finishDetails.innerHTML = details.map(d => `
      <div class="o5-finish-row">
        <span>Zone ${d.zone_num}</span>
        <span class="${d.correct?'correct':'wrong'}">${d.correct?'+5 pts ✓':'—'}</span>
      </div>`).join('');
      finishOverlay.classList.add('show');

      // Disable all buttons
      document.querySelectorAll('.o5-btn').forEach(b => b.disabled = true);

      // Send to mini_5_submit.php
      const correctCount = details.filter(d => d.correct).length;
      const answersData = details.filter(d => d.answer).map(d => ({
        zone: d.zone_num,
        answer: d.answer,
        expected: d.expected
      }));

      const payload = {
        csrf,
        mini_id: miniId,
        game_id: gameId,
        correct_count: correctCount,
        time: elapsed,
        answers: answersData
      };

      fetch('mini_5_submit.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json'
          },
          body: JSON.stringify(payload)
        })
        .then(r => r.json())
        .then(json => {
          if (json?.ok) {
            if (gameId > 0) {
              window.location.href = 'home.php'; // À la fin, retour à l'accueil
            } else {
              window.location.href = 'home.php';
            }
          } else {
            alert('Erreur : ' + (json?.error || 'inconnue'));
          }
        })
        .catch(e => {
          console.error(e);
          window.location.href = 'home.php';
        });
    }

    // ── Init ──
    // Only set timer display on load — everything else deferred to startBtn click
    document.addEventListener('DOMContentLoaded', () => {
      timerEl.textContent = formatTime(TOTAL_SECS);
    });

    // Slideup animation
    const style = document.createElement('style');
    style.textContent = `@keyframes slideUp{from{transform:translateX(-50%) translateY(20px);opacity:0}to{transform:translateX(-50%) translateY(0);opacity:1}}`;
    document.head.appendChild(style);

    zones.forEach(z => {
      if (!z.image) return;
      const img = new Image();
      img.src = z.image;
    });
  })();
</script>