<?php
// mini_games/mini_1.php — Labyrinthe de maïs avec boosts Genapi
// Session déjà gérée par play_minigame.php
?>
<style>
    /* Encapsulation CSS pour éviter les conflits - approche minimale */
    .maze-game-wrapper {
        display: block;
        all: revert;
    }

    .maze-game-wrapper * {
        box-sizing: border-box;
        margin: 0;
        padding: 0;
    }

    .maze-container {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 16px;
        padding: 12px;
        background: #0f1729;
        min-height: 60vh;
    }

    @media (max-width: 480px) {
        .maze-container {
            gap: 12px;
            padding: 8px;
        }
    }

    .maze-header {
        text-align: center;
        color: #e6eef8;
    }

    .maze-header h2 {
        margin: 0 0 8px;
        font-size: 20px;
        color: #7c5cff;
    }

    .maze-header p {
        margin: 0;
        font-size: 13px;
        color: rgba(230, 238, 248, 0.7);
    }

    .maze-stats {
        display: flex;
        gap: 20px;
        justify-content: center;
        width: 100%;
        max-width: 100%;
        padding: 12px;
        background: rgba(124, 92, 255, 0.1);
        border-radius: 8px;
        border: 1px solid rgba(124, 92, 255, 0.3);
    }

    .stat {
        text-align: center;
    }

    .stat-label {
        font-size: 11px;
        color: rgba(230, 238, 248, 0.6);
        text-transform: uppercase;
        margin-bottom: 4px;
    }

    .stat-value {
        font-size: 18px;
        font-weight: bold;
        color: #7c5cff;
    }

    #mazeCanvas {
        border: 2px solid #7c5cff;
        background: #1a2850;
        border-radius: 8px;
        width: 100%;
        height: auto;
        aspect-ratio: 1 / 1;
        max-height: 500px;
        display: block;
        image-rendering: pixelated;
        image-rendering: crisp-edges;
    }

    @media (max-width: 480px) {
        #mazeCanvas {
            max-height: 350px;
        }
    }

    .maze-controls {
        display: flex;
        flex-direction: column;
        gap: 12px;
        width: 100%;
        max-width: 320px;
    }

    .dpad {
        display: grid;
        grid-template-columns: 1fr 1fr 1fr;
        grid-template-rows: 1fr 1fr 1fr;
        gap: 8px;
        width: 100%;
        aspect-ratio: 1;
        max-width: 200px;
        margin: 0 auto;
    }

    @media (max-width: 480px) {
        .dpad {
            max-width: 160px;
            gap: 6px;
        }
    }

    .dpad-btn {
        border: 0;
        border-radius: 6px;
        background: rgba(124, 92, 255, 0.3);
        color: #7c5cff;
        font-weight: bold;
        font-size: 14px;
        cursor: pointer;
        touch-action: manipulation;
        user-select: none;
        transition: all 0.05s;
    }

    .dpad-btn:active {
        background: rgba(124, 92, 255, 0.8);
        transform: scale(0.95);
    }

    .dpad-btn:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    .dpad-up {
        grid-column: 2;
        grid-row: 1;
    }

    .dpad-left {
        grid-column: 1;
        grid-row: 2;
    }

    .dpad-center {
        grid-column: 2;
        grid-row: 2;
        background: rgba(76, 192, 255, 0.2);
        color: #4cc0ff;
    }

    .dpad-right {
        grid-column: 3;
        grid-row: 2;
    }

    .dpad-down {
        grid-column: 2;
        grid-row: 3;
    }

    .maze-info {
        text-align: center;
        font-size: 12px;
        color: rgba(230, 238, 248, 0.6);
        margin-top: 8px;
    }

    .btn-start {
        width: 100%;
        padding: 14px;
        border-radius: 8px;
        border: 0;
        background: linear-gradient(90deg, #7c5cff, #4cc0ff);
        color: #04102a;
        font-weight: 600;
        cursor: pointer;
        font-size: 14px;
        transition: opacity 0.2s, transform 0.1s;
        touch-action: manipulation;
        -webkit-tap-highlight-color: transparent;
    }

    .btn-start:hover:not(:disabled) {
        opacity: 0.9;
    }

    .btn-start:active:not(:disabled) {
        transform: scale(0.98);
    }

    .btn-start:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }

    .maze-screen {
        display: none;
        width: 100%;
    }

    .maze-screen.active {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 16px;
    }

    .start-screen.active {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .start-screen {
        display: none;
        text-align: center;
        color: #e6eef8;
    }

    .finish-screen {
        display: none;
        text-align: center;
        color: #e6eef8;
    }

    .finish-screen.active {
        display: flex;
        flex-direction: column;
        gap: 16px;
        padding: 24px;
    }

    .finish-screen h3 {
        margin: 0;
        font-size: 24px;
        color: #7c5cff;
    }

    .finish-screen .final-stats {
        background: rgba(124, 92, 255, 0.1);
        padding: 16px;
        border-radius: 8px;
        border: 1px solid rgba(124, 92, 255, 0.3);
    }

    .finish-screen .final-stat {
        margin: 8px 0;
        font-size: 16px;
    }

    .finish-screen .final-stat-label {
        color: rgba(230, 238, 248, 0.7);
        font-size: 12px;
    }

    .finish-screen .final-stat-value {
        color: #7c5cff;
        font-weight: bold;
        font-size: 20px;
    }
</style>

<div class="maze-game-wrapper">
    <div class="maze-container">
        <!-- ÉCRAN DÉMARRAGE -->
        <div class="start-screen active" id="startScreen">
            <div class="maze-header">
                <h2>🌽 Labyrinthe de Maïs 🌽</h2>
                <p>Peux-tu trouver la sortie le plus rapidement possible ?</p>
            </div>

            <div style="padding: 20px; text-align: center; color: rgba(230, 238, 248, 0.8); font-size: 13px;">
                <p>⏱️ Temps maximum pour le meilleur score : <strong>2 min</strong></p><br>
                <p>🧴 Collecte les Boosts Génépi pour accélérer et gagner 1 point bonus !</p><br>
                <p>📍 Trouve la sortie en bas à droite (carré vert)</p>
            </div>

            <button class="btn-start" id="startBtn">Entrer dans le labyrinthe 🚀</button>
        </div>

        <!-- AUDIO -->
        <audio id="labyrinthMusic" loop>
            <source src="../media/musique/laby.mp3" type="audio/mpeg">
        </audio>
        <audio id="boostSound">
            <source src="../media/musique/boost.mp3" type="audio/mpeg">
        </audio>

        <!-- ÉCRAN JEU -->
        <div class="maze-screen" id="gameScreen">
            <div class="maze-header">
                <h2>🌽 Labyrinthe de Maïs 🌽</h2>
            </div>

            <div class="maze-stats">
                <div class="stat">
                    <div class="stat-label">Temps</div>
                    <div class="stat-value" id="timerDisplay">00:00</div>
                </div>
                <div class="stat">
                    <div class="stat-label">Boosts restant</div>
                    <div class="stat-value" id="boostCounter">7</div>
                </div>
            </div>

            <canvas id="mazeCanvas" width="400" height="400" style="display: block; width: 100%; height: 400px;"></canvas>

            <div class="maze-controls">
                <div class="dpad" id="dpad">
                    <button class="dpad-btn dpad-up" data-direction="up">▲</button>
                    <button class="dpad-btn dpad-left" data-direction="left">◄</button>
                    <button class="dpad-btn dpad-center" disabled>●</button>
                    <button class="dpad-btn dpad-right" data-direction="right">►</button>
                    <button class="dpad-btn dpad-down" data-direction="down">▼</button>
                </div>
                <div class="maze-info" id="gameInfo"></div>
            </div>
        </div>

        <!-- ÉCRAN FIN -->
        <div class="finish-screen" id="finishScreen">
            <h3>🎉 Bravo ! 🎉</h3>
            <p style="margin: 0 0 16px; color: rgba(230, 238, 248, 0.7);">Vous avez trouvé la sortie !</p>

            <div class="final-stats">
                <div class="final-stat">
                    <div class="final-stat-label">Temps écoulé</div>
                    <div class="final-stat-value" id="finalTime">00:00</div>
                </div>
                <div class="final-stat">
                    <div class="final-stat-label">Points temps</div>
                    <div class="final-stat-value" id="finalBaseScore">0</div>
                </div>
                <div class="final-stat">
                    <div class="final-stat-label">🧴 Points Génépi bonus</div>
                    <div class="final-stat-value" id="finalBoostScore" style="color: #ffd700;">0</div>
                </div>
                <hr style="border: 0; border-top: 1px solid rgba(255, 255, 255, 0.2); margin: 12px 0;">
                <div class="final-stat">
                    <div class="final-stat-label" style="font-size: 13px; font-weight: bold;">TOTAL</div>
                    <div class="final-stat-value" id="finalScore" style="font-size: 24px; color: #7c5cff;">0</div>
                </div>
            </div>

            <div id="finalSaveMessage" style="margin-top: 20px; padding: 16px; background: rgba(124, 92, 255, 0.2); border-radius: 8px; color: rgba(230, 238, 248, 0.8); font-size: 13px; text-align: center;">
                📤 Enregistrement du résultat dans <strong><span id="finalCountdown">10</span>s</strong>...
            </div>
        </div>
    </div>
</div>

<script>
    // ====== CONFIGURATION ======
    const VIEWPORT_SIZE = 400;
    const VISIBLE_TILES = 10; // On force l'affichage de 10 cases
    const NEW_TILE_SIZE = VIEWPORT_SIZE / VISIBLE_TILES; // Soit 40px par case

    const CONFIG = {
        WORLD_WIDTH: NEW_TILE_SIZE * 40,
        WORLD_HEIGHT: NEW_TILE_SIZE * 50,
        VIEWPORT_WIDTH: VIEWPORT_SIZE,
        VIEWPORT_HEIGHT: VIEWPORT_SIZE,
        TILE_SIZE: NEW_TILE_SIZE,
        // On garde le ratio 16/24 -> le perso occupe ~65% de la case
        PLAYER_SIZE: NEW_TILE_SIZE * 0.65,
        MIN_TIME: 120, // 2 min -> score de base maximum
        MAX_TIME: 180, // 3 min 00 sec-> 0 point de base (hors boosts)
        MAX_SCORE: 15,
        POINT_LOSS_INTERVAL: 8, // -1 point toutes les 8 secondes après MIN_TIME
        NUM_BOOSTS: 15,
        BOOST_DURATION: 5,
        // Délai (secondes) d'affichage du podium avant d'envoyer le résultat
        SAVE_DELAY: 15,
        // Vitesse adaptée à la nouvelle taille des cases
        SPEED_NORMAL: 3.0,
        SPEED_BOOSTED: 6.0
    };

    // ====== FONCTION SPRITE PLAYER ======
    function drawPlayerSprite(ctx, x, y, isBoosted) {
        const size = CONFIG.PLAYER_SIZE;

        // Choisir le bon sprite selon l'état
        const sprite = isBoosted && spriteImages.playerBoost ?
            spriteImages.playerBoost :
            spriteImages.player;

        if (sprite) {
            ctx.drawImage(sprite, x - size / 2, y - size / 2, size, size);
            return;
        }

        // Fallback pixel art existant
        ctx.save();
        ctx.translate(x, y);

        if (isBoosted) {
            ctx.fillStyle = '#ffbb33';
        } else {
            ctx.fillStyle = '#4488ff';
        }

        ctx.fillRect(-size / 2, -size / 2, size, size);

        ctx.fillStyle = '#000';
        ctx.fillRect(-size / 3, -size / 4, 2, 2);
        ctx.fillRect(size / 3 - 2, -size / 4, 2, 2);

        ctx.fillStyle = isBoosted ? '#ff0000' : '#ffffff';
        ctx.fillRect(-size / 4, size / 4, size / 2, 1);

        ctx.restore();
    }

    // ====== CHARGEMENT SPRITES ======
    const spriteImages = {
        cornWall: null,
        genepi: null,
        player: null,
        playerBoost: null
    };

    function loadSprites() {
        return Promise.all([
            new Promise((resolve) => {
                const img = new Image();
                img.onload = () => {
                    spriteImages.cornWall = img;
                    resolve();
                };
                img.onerror = () => {
                    console.error('Erreur chargement mur_maïs.png');
                    resolve();
                };
                img.src = '../media/sprite/mur_maïs.png';
            }),
            new Promise((resolve) => {
                const img = new Image();
                img.onload = () => {
                    spriteImages.genepi = img;
                    resolve();
                };
                img.onerror = () => {
                    console.error('Erreur chargement genepi.png');
                    resolve();
                };
                img.src = '../media/sprite/genepi.png';
            }),
            new Promise((resolve) => {
                const img = new Image();
                img.onload = () => {
                    spriteImages.player = img;
                    resolve();
                };
                img.onerror = () => {
                    console.error('Erreur chargement player.png');
                    resolve();
                };
                img.src = '../media/sprite/player.png';
            }),
            new Promise((resolve) => {
                const img = new Image();
                img.onload = () => {
                    spriteImages.playerBoost = img;
                    resolve();
                };
                img.onerror = () => {
                    console.error('Erreur chargement playerBoost.png');
                    resolve();
                };
                img.src = '../media/sprite/playerBoost.png';
            }),
        ]);
    }

    // ====== FONCTION SPRITE MUR DE MAÏS ======
    function drawCornWall(ctx, x, y, w, h) {
        if (spriteImages.cornWall) {
            ctx.drawImage(spriteImages.cornWall, x, y, w, h);
        } else {
            ctx.fillStyle = '#d4941e';
            ctx.fillRect(x, y, w, h);
        }
    }

    // ====== CLASSE JOUEUR ======
    class Player {
        constructor(x, y) {
            this.x = x;
            this.y = y;
            this.width = CONFIG.PLAYER_SIZE;
            this.height = CONFIG.PLAYER_SIZE;
            this.speedX = 0;
            this.speedY = 0;
            this.speed = CONFIG.SPEED_NORMAL;
            this.boosted = false;
            this.boostTime = 0;
        }

        update() {
            this.x += this.speedX * this.speed;
            this.y += this.speedY * this.speed;
        }

        // Découpe du compte à rebours du boost hors de update() afin
        // qu'il continue de s'écouler même si le joueur est immobilisé
        // (arrêt volontaire ou blocage contre un mur).
        tickBoost() {
            if (this.boosted) {
                this.boostTime--;
                if (this.boostTime <= 0) {
                    this.boosted = false;
                    this.speed = CONFIG.SPEED_NORMAL;
                    this.boostTime = 0;
                }
            }
        }

        applyBoost() {
            this.boosted = true;
            this.boostTime = CONFIG.BOOST_DURATION * 60;
            this.speed = CONFIG.SPEED_BOOSTED;
        }

        draw(ctx) {
            drawPlayerSprite(ctx, this.x, this.y, this.boosted);
        }

        getBounds() {
            return {
                x: this.x - this.width / 2,
                y: this.y - this.height / 2,
                width: this.width,
                height: this.height
            };
        }
    }

    // ====== CLASSE BOOST ======
    class Boost {
        constructor(x, y) {
            this.x = x;
            this.y = y;
            this.size = 16;
            this.collected = false;
        }

        draw(ctx, cameraX, cameraY) {
            if (this.collected) return;
            const screenX = this.x - cameraX;
            const screenY = this.y - cameraY;
            if (spriteImages.genepi) {
                ctx.drawImage(spriteImages.genepi, screenX - this.size / 2, screenY - this.size / 2, this.size, this.size);
            } else {
                ctx.fillStyle = '#ffd700';
                ctx.fillRect(screenX - this.size / 2, screenY - this.size / 2, this.size, this.size);
                ctx.strokeStyle = '#ffaa00';
                ctx.lineWidth = 2;
                ctx.strokeRect(screenX - this.size / 2, screenY - this.size / 2, this.size, this.size);
            }
        }

        checkCollision(playerBounds) {
            if (this.collected) return false;
            return !(
                playerBounds.x + playerBounds.width < this.x - this.size / 2 ||
                playerBounds.x > this.x + this.size / 2 ||
                playerBounds.y + playerBounds.height < this.y - this.size / 2 ||
                playerBounds.y > this.y + this.size / 2
            );
        }
    }

    // ====== CLASSE LABYRINTHE ======
    class Maze {
        constructor() {
            this.tiles = [];
            this.generateMaze();
        }

        generateMaze() {
            const cols = CONFIG.WORLD_WIDTH / CONFIG.TILE_SIZE;
            const rows = CONFIG.WORLD_HEIGHT / CONFIG.TILE_SIZE;

            for (let r = 0; r < rows; r++) {
                this.tiles[r] = [];
                for (let c = 0; c < cols; c++) {
                    if (r === 0 || r === rows - 1 || c === 0 || c === cols - 1) {
                        this.tiles[r][c] = 1;
                    } else {
                        this.tiles[r][c] = 0;
                    }
                }
            }

            this.addWalls();
        }

        addWalls() {
            // Labyrinthe organique inspiré de l'image avec chemin sinueux
            const walls = [
                [1, 16, 1, 16],
                [1, 29, 1, 29],
                [1, 35, 1, 35],
                [2, 3, 2, 9],
                [2, 11, 2, 15],
                [2, 17, 2, 21],
                [2, 23, 2, 29],
                [2, 31, 2, 34],
                [2, 38, 2, 38],
                [3, 9, 3, 9],
                [3, 12, 3, 12],
                [3, 27, 3, 27],
                [3, 32, 3, 32],
                [3, 38, 3, 38],
                [4, 1, 4, 7],
                [4, 9, 4, 9],
                [4, 12, 4, 12],
                [4, 15, 4, 27],
                [4, 32, 4, 32],
                [4, 29, 4, 29],
                [4, 35, 4, 35],
                [4, 38, 4, 38],
                [5, 9, 5, 9],
                [5, 15, 5, 15],
                [5, 21, 5, 21],
                [5, 29, 5, 29],
                [5, 32, 5, 32],
                [5, 35, 5, 35],
                [5, 38, 5, 38],
                [6, 3, 6, 15],
                [6, 17, 6, 17],
                [6, 21, 6, 21],
                [6, 23, 6, 29],
                [6, 32, 6, 32],
                [6, 35, 6, 35],
                [6, 38, 6, 38],
                [7, 17, 7, 17],
                [7, 29, 7, 29],
                [7, 35, 7, 35],
                [7, 38, 7, 38],
                [8, 1, 8, 13],
                [8, 17, 8, 35],
                [8, 38, 8, 38],
                [9, 13, 9, 13],
                [9, 19, 9, 19],
                [9, 29, 9, 29],
                [9, 38, 9, 38],
                [10, 3, 10, 11],
                [10, 13, 10, 19],
                [10, 29, 10, 29],
                [10, 31, 10, 35],
                [10, 38, 10, 38],
                [11, 3, 11, 3],
                [11, 7, 11, 7],
                [11, 11, 11, 11],
                [11, 21, 11, 26],
                [11, 29, 11, 29],
                [11, 31, 11, 31],
                [11, 38, 11, 38],
                [12, 3, 12, 3],
                [12, 9, 12, 9],
                [12, 11, 12, 17],
                [12, 21, 12, 21],
                [12, 26, 12, 26],
                [12, 29, 12, 29],
                [12, 31, 12, 35],
                [12, 38, 12, 38],
                [13, 3, 13, 6],
                [13, 9, 13, 9],
                [13, 21, 13, 21],
                [13, 23, 13, 26],
                [13, 29, 13, 29],
                [13, 38, 13, 38],
                [14, 6, 14, 18],
                [14, 21, 14, 21],
                [14, 23, 14, 23],
                [14, 29, 14, 29],
                [14, 31, 14, 35],
                [14, 38, 14, 38],
                [15, 1, 15, 4],
                [15, 6, 15, 6],
                [15, 21, 15, 21],
                [15, 23, 15, 23],
                [15, 25, 15, 29],
                [15, 34, 15, 36],
                [15, 38, 15, 38],
                [16, 6, 16, 6],
                [16, 9, 16, 21],
                [16, 23, 16, 23],
                [16, 25, 16, 25],
                [16, 31, 16, 32],
                [16, 36, 16, 36],
                [16, 38, 16, 38],
                [17, 3, 17, 6],
                [17, 9, 17, 9],
                [17, 23, 17, 23],
                [17, 25, 17, 34],
                [17, 36, 17, 36],
                [17, 38, 17, 38],
                [18, 6, 18, 6],
                [18, 9, 18, 9],
                [18, 15, 18, 19],
                [18, 23, 18, 23],
                [18, 34, 18, 34],
                [18, 36, 18, 36],
                [18, 38, 18, 38],
                [19, 1, 19, 4],
                [19, 6, 19, 6],
                [19, 9, 19, 9],
                [19, 11, 19, 16],
                [19, 19, 19, 19],
                [19, 23, 19, 31],
                [19, 34, 19, 34],
                [19, 36, 19, 36],
                [19, 38, 19, 38],
                [20, 6, 20, 6],
                [20, 9, 20, 9],
                [20, 11, 20, 11],
                [20, 16, 20, 16],
                [20, 19, 20, 21],
                [20, 31, 20, 31],
                [20, 34, 20, 36],
                [20, 38, 20, 38],
                [21, 6, 21, 6],
                [21, 9, 21, 9],
                [21, 11, 21, 11],
                [21, 14, 21, 14],
                [21, 16, 21, 16],
                [21, 21, 21, 21],
                [21, 38, 21, 38],
                [22, 4, 22, 6],
                [22, 9, 22, 9],
                [22, 11, 22, 11],
                [22, 14, 22, 14],
                [22, 16, 22, 16],
                [22, 18, 22, 18],
                [22, 21, 22, 21],
                [22, 24, 22, 24],
                [22, 26, 22, 36],
                [22, 38, 22, 38],
                [23, 4, 23, 4],
                [23, 9, 23, 9],
                [23, 11, 23, 12],
                [23, 14, 23, 14],
                [23, 16, 23, 16],
                [23, 18, 23, 18],
                [23, 21, 23, 21],
                [23, 24, 23, 24],
                [23, 26, 23, 26],
                [23, 36, 23, 36],
                [23, 38, 23, 38],
                [24, 4, 24, 4],
                [24, 7, 24, 9],
                [24, 11, 24, 11],
                [24, 14, 24, 14],
                [24, 18, 24, 18],
                [24, 21, 24, 21],
                [24, 24, 24, 24],
                [24, 26, 24, 26],
                [24, 36, 24, 36],
                [24, 38, 24, 38],
                [25, 1, 25, 4],
                [25, 7, 25, 7],
                [25, 11, 25, 11],
                [25, 13, 25, 14],
                [25, 18, 25, 18],
                [25, 21, 25, 21],
                [25, 24, 25, 24],
                [25, 26, 25, 26],
                [25, 28, 25, 34],
                [25, 36, 25, 36],
                [25, 38, 25, 38],
                [26, 7, 26, 7],
                [26, 9, 26, 11],
                [26, 14, 26, 14],
                [26, 18, 26, 18],
                [26, 24, 26, 24],
                [26, 26, 26, 26],
                [26, 28, 26, 28],
                [26, 34, 26, 34],
                [26, 36, 26, 36],
                [26, 38, 26, 38],
                [27, 7, 27, 7],
                [27, 9, 27, 11],
                [27, 13, 27, 18],
                [27, 20, 27, 24],
                [27, 26, 27, 26],
                [27, 28, 27, 28],
                [27, 30, 27, 32],
                [27, 34, 27, 34],
                [27, 36, 27, 36],
                [27, 38, 27, 38],
                [28, 3, 28, 7],
                [28, 11, 28, 11],
                [28, 26, 28, 26],
                [28, 28, 28, 28],
                [28, 30, 28, 30],
                [28, 32, 28, 32],
                [28, 34, 28, 34],
                [28, 36, 28, 36],
                [28, 38, 28, 38],
                [29, 3, 29, 3],
                [29, 7, 29, 9],
                [29, 11, 29, 14],
                [29, 16, 29, 26],
                [29, 28, 29, 28],
                [29, 30, 29, 30],
                [29, 32, 29, 32],
                [29, 34, 29, 34],
                [29, 36, 29, 36],
                [29, 38, 29, 38],
                [30, 3, 30, 3],
                [30, 11, 30, 11],
                [30, 16, 30, 16],
                [30, 28, 30, 28],
                [30, 32, 30, 32],
                [30, 34, 30, 34],
                [30, 36, 30, 36],
                [31, 3, 31, 3],
                [31, 5, 31, 11],
                [31, 16, 31, 16],
                [31, 18, 31, 32],
                [31, 34, 31, 34],
                [31, 36, 31, 40],
                [32, 3, 32, 3],
                [32, 7, 32, 7],
                [32, 13, 32, 16],
                [32, 18, 32, 18],
                [32, 32, 32, 32],
                [32, 34, 32, 34],
                [32, 36, 32, 36],
                [33, 3, 33, 3],
                [33, 9, 33, 9],
                [33, 16, 33, 16],
                [33, 18, 33, 18],
                [33, 21, 33, 28],
                [33, 30, 33, 30],
                [33, 32, 33, 32],
                [33, 34, 33, 34],
                [33, 36, 33, 36],
                [33, 38, 33, 38],
                [34, 3, 34, 12],
                [34, 16, 34, 16],
                [34, 18, 34, 18],
                [34, 21, 34, 21],
                [34, 28, 34, 28],
                [34, 30, 34, 30],
                [34, 32, 34, 32],
                [34, 34, 34, 34],
                [34, 36, 34, 36],
                [34, 38, 34, 38],
                [35, 12, 35, 14],
                [35, 16, 35, 16],
                [35, 21, 35, 21],
                [35, 23, 35, 26],
                [35, 28, 35, 28],
                [35, 30, 35, 30],
                [35, 32, 35, 32],
                [35, 34, 35, 34],
                [35, 36, 35, 36],
                [35, 38, 35, 38],
                [36, 1, 36, 10],
                [36, 12, 36, 12],
                [36, 16, 36, 16],
                [36, 21, 36, 21],
                [36, 23, 36, 23],
                [36, 26, 36, 26],
                [36, 28, 36, 28],
                [36, 30, 36, 30],
                [36, 32, 36, 32],
                [36, 34, 36, 34],
                [36, 36, 36, 36],
                [36, 38, 36, 38],
                [37, 10, 37, 10],
                [37, 12, 37, 12],
                [37, 14, 37, 16],
                [37, 18, 37, 18],
                [37, 21, 37, 21],
                [37, 23, 37, 23],
                [37, 26, 37, 26],
                [37, 28, 37, 28],
                [37, 30, 37, 32],
                [37, 34, 37, 34],
                [37, 36, 37, 36],
                [37, 38, 37, 38],
                [38, 10, 38, 10],
                [38, 12, 38, 12],
                [38, 16, 38, 16],
                [38, 18, 38, 18],
                [38, 21, 38, 21],
                [38, 23, 38, 23],
                [38, 26, 38, 26],
                [38, 28, 38, 28],
                [38, 34, 38, 34],
                [38, 36, 38, 36],
                [38, 38, 38, 38],
                [39, 3, 39, 5],
                [39, 10, 39, 10],
                [39, 12, 39, 14],
                [39, 16, 39, 16],
                [39, 18, 39, 18],
                [39, 21, 39, 21],
                [39, 23, 39, 23],
                [39, 26, 39, 26],
                [39, 28, 39, 34],
                [39, 36, 39, 36],
                [39, 38, 39, 38],
                [40, 3, 40, 3],
                [40, 5, 40, 5],
                [40, 10, 40, 10],
                [40, 12, 40, 12],
                [40, 16, 40, 16],
                [40, 18, 40, 18],
                [40, 21, 40, 21],
                [40, 23, 40, 23],
                [40, 26, 40, 26],
                [40, 36, 40, 36],
                [40, 38, 40, 38],
                [41, 3, 41, 3],
                [41, 5, 41, 7],
                [41, 10, 41, 10],
                [41, 12, 41, 12],
                [41, 14, 41, 16],
                [41, 18, 41, 18],
                [41, 21, 41, 21],
                [41, 26, 41, 33],
                [41, 35, 41, 36],
                [41, 38, 41, 38],
                [42, 3, 42, 3],
                [42, 7, 42, 7],
                [42, 10, 42, 10],
                [42, 12, 42, 12],
                [42, 16, 42, 16],
                [42, 18, 42, 18],
                [42, 21, 42, 21],
                [42, 23, 42, 23],
                [42, 26, 42, 26],
                [42, 31, 42, 31],
                [42, 38, 42, 38],
                [43, 3, 43, 5],
                [43, 7, 43, 7],
                [43, 10, 43, 10],
                [43, 12, 43, 12],
                [43, 16, 43, 16],
                [43, 21, 43, 21],
                [43, 23, 43, 23],
                [43, 25, 43, 26],
                [43, 31, 43, 31],
                [43, 38, 43, 38],
                [44, 3, 44, 3],
                [44, 12, 44, 12],
                [44, 16, 44, 16],
                [44, 18, 44, 18],
                [44, 21, 44, 21],
                [44, 23, 44, 23],
                [44, 28, 44, 28],
                [44, 31, 44, 38],
                [45, 3, 45, 3],
                [45, 6, 45, 16],
                [45, 18, 45, 18],
                [45, 21, 45, 21],
                [45, 23, 45, 23],
                [45, 28, 45, 28],
                [46, 3, 46, 3],
                [46, 6, 46, 6],
                [46, 18, 46, 18],
                [46, 21, 46, 21],
                [46, 23, 46, 40],
                [47, 3, 47, 6],
                [47, 8, 47, 18],
                [47, 21, 47, 21],
                [48, 8, 48, 8],
                [48, 21, 48, 21],

            ];

            for (const [sr, sc, er, ec] of walls) {
                if (sr === er) {
                    for (let c = Math.min(sc, ec); c <= Math.max(sc, ec); c++) {
                        if (sr < this.tiles.length && c < this.tiles[sr].length) {
                            this.tiles[sr][c] = 1;
                        }
                    }
                } else {
                    for (let r = Math.min(sr, er); r <= Math.max(sr, er); r++) {
                        if (r < this.tiles.length && sc < this.tiles[r].length) {
                            this.tiles[r][sc] = 1;
                        }
                    }
                }
            }
        }

        getTile(x, y) {
            const row = Math.floor(y / CONFIG.TILE_SIZE);
            const col = Math.floor(x / CONFIG.TILE_SIZE);
            if (row < 0 || row >= this.tiles.length || col < 0 || col >= this.tiles[row].length) {
                return 1;
            }
            return this.tiles[row][col];
        }

        checkCollision(playerBounds) {
            const corners = [{
                    x: playerBounds.x,
                    y: playerBounds.y
                },
                {
                    x: playerBounds.x + playerBounds.width,
                    y: playerBounds.y
                },
                {
                    x: playerBounds.x,
                    y: playerBounds.y + playerBounds.height
                },
                {
                    x: playerBounds.x + playerBounds.width,
                    y: playerBounds.y + playerBounds.height
                }
            ];

            for (const corner of corners) {
                if (this.getTile(corner.x, corner.y) === 1) {
                    return true;
                }
            }
            return false;
        }

        draw(ctx, cameraX, cameraY) {
            const startRow = Math.max(0, Math.floor(cameraY / CONFIG.TILE_SIZE) - 1);
            const startCol = Math.max(0, Math.floor(cameraX / CONFIG.TILE_SIZE) - 1);
            const endRow = Math.min(this.tiles.length, Math.ceil((cameraY + CONFIG.VIEWPORT_HEIGHT) / CONFIG.TILE_SIZE) + 1);
            const endCol = Math.min(this.tiles[0].length, Math.ceil((cameraX + CONFIG.VIEWPORT_WIDTH) / CONFIG.TILE_SIZE) + 1);

            for (let r = startRow; r < endRow; r++) {
                for (let c = startCol; c < endCol; c++) {
                    const screenX = c * CONFIG.TILE_SIZE - cameraX;
                    const screenY = r * CONFIG.TILE_SIZE - cameraY;

                    // Fond terre marron pour tous les chemins
                    if (this.tiles[r][c] === 0) {
                        ctx.fillStyle = '#8B4513';
                        ctx.fillRect(screenX, screenY, CONFIG.TILE_SIZE, CONFIG.TILE_SIZE);
                    }

                    // Murs de maïs
                    if (this.tiles[r][c] === 1) {
                        drawCornWall(ctx, screenX, screenY, CONFIG.TILE_SIZE, CONFIG.TILE_SIZE);
                    }
                }
            }
        }

        drawExit(ctx, cameraX, cameraY) {
            const exitCol = Math.floor(CONFIG.WORLD_WIDTH / CONFIG.TILE_SIZE) - 3;
            const exitRow = Math.floor(CONFIG.WORLD_HEIGHT / CONFIG.TILE_SIZE) - 3;
            const screenX = exitCol * CONFIG.TILE_SIZE - cameraX;
            const screenY = exitRow * CONFIG.TILE_SIZE - cameraY;

            ctx.fillStyle = '#00ff00';
            ctx.fillRect(screenX, screenY, CONFIG.TILE_SIZE * 2, CONFIG.TILE_SIZE * 2);
            ctx.fillStyle = '#00aa00';
            ctx.font = 'bold 10px Arial'; // Police un peu plus petite pour le 24px
            ctx.textAlign = "center";
            ctx.fillText('EXIT', screenX + CONFIG.TILE_SIZE, screenY + CONFIG.TILE_SIZE + 5);
        }

        getExitBounds() {
            const exitCol = Math.floor(CONFIG.WORLD_WIDTH / CONFIG.TILE_SIZE) - 3;
            const exitRow = Math.floor(CONFIG.WORLD_HEIGHT / CONFIG.TILE_SIZE) - 3;
            return {
                x: exitCol * CONFIG.TILE_SIZE,
                y: exitRow * CONFIG.TILE_SIZE,
                width: CONFIG.TILE_SIZE * 2,
                height: CONFIG.TILE_SIZE * 2
            };
        }
    }

    // ====== CLASSE JEU ======
    class Game {
        constructor() {
            this.canvas = document.getElementById('mazeCanvas');
            this.ctx = this.canvas.getContext('2d');
            this.maze = new Maze();
            this.player = new Player(56, 56);
            this.boosts = this.spawnBoosts();
            this.cameraX = 0;
            this.cameraY = 0;
            this.startTime = null;
            this.gameRunning = false;
            this.finished = false;
            this.animationId = null;
            this.keys = {};
            // Set pour gérer les directions actuellement pressées
            this.pressedDirections = new Set();
            // Ids pour temporisation d'envoi des résultats
            this.reportTimeoutId = null;
            this.reportIntervalId = null;

            this.setupKeyboard();
            this.setupDPad();
        }

        spawnBoosts() {
            const boosts = [];
            // Boosts dispersés stratégiquement dans le labyrinthe
            const positions = [
                [700, 60],
                [1340, 60],
                [740, 380],
                [1220, 380],
                [1020, 500],
                [300, 620],
                [140, 860],
                [1300, 860],
                [340, 1060],
                [780, 1060],
                [1260, 1140],
                [1260, 1460],
                [580, 1740],
                [380, 1940],
                [900, 1940],
            ];

            for (const [x, y] of positions) {
                boosts.push(new Boost(x, y));
            }
            return boosts;
        }

        setupKeyboard() {
            document.addEventListener('keydown', (e) => {
                if (!this.gameRunning) return;
                const key = e.key.toLowerCase();
                this.keys[key] = true;

                // Touches supportées
                const arrowKeys = ['arrowup', 'arrowdown', 'arrowleft', 'arrowright'];
                const wasdKeys = ['w', 'a', 's', 'd'];

                if (arrowKeys.includes(key) || wasdKeys.includes(key)) {
                    e.preventDefault();
                    // Ajouter la direction au Set des touches pressées
                    if (key === 'w' || key === 'arrowup') {
                        this.pressedDirections.add('up');
                        this.pressedDirections.delete('down');
                    } else if (key === 's' || key === 'arrowdown') {
                        this.pressedDirections.add('down');
                        this.pressedDirections.delete('up');
                    } else if (key === 'a' || key === 'arrowleft') {
                        this.pressedDirections.add('left');
                        this.pressedDirections.delete('right');
                    } else if (key === 'd' || key === 'arrowright') {
                        this.pressedDirections.add('right');
                        this.pressedDirections.delete('left');
                    }
                }
            });

            document.addEventListener('keyup', (e) => {
                const key = e.key.toLowerCase();
                this.keys[key] = false;

                // Arrêter le mouvement si c'est une touche de direction
                const arrowKeys = ['arrowup', 'arrowdown', 'arrowleft', 'arrowright'];
                const wasdKeys = ['w', 'a', 's', 'd'];

                if (arrowKeys.includes(key) || wasdKeys.includes(key)) {
                    // Retirer la direction du Set
                    if (key === 'w' || key === 'arrowup') {
                        this.pressedDirections.delete('up');
                    } else if (key === 's' || key === 'arrowdown') {
                        this.pressedDirections.delete('down');
                    } else if (key === 'a' || key === 'arrowleft') {
                        this.pressedDirections.delete('left');
                    } else if (key === 'd' || key === 'arrowright') {
                        this.pressedDirections.delete('right');
                    }
                }
            });
        }

        setupDPad() {
            const dpadBtns = document.querySelectorAll('.dpad-btn[data-direction]');
            dpadBtns.forEach(btn => {
                const direction = btn.dataset.direction;

                btn.addEventListener('mousedown', () => {
                    if (!this.gameRunning) return;
                    this.addDirection(direction);
                });

                btn.addEventListener('mouseup', () => {
                    this.removeDirection(direction);
                });

                // Gérer le cas où on quitte le bouton pendant le touch
                btn.addEventListener('mouseleave', () => {
                    this.removeDirection(direction);
                });

                btn.addEventListener('touchstart', (e) => {
                    if (!this.gameRunning) return;
                    e.preventDefault();
                    this.addDirection(direction);
                });

                btn.addEventListener('touchend', (e) => {
                    e.preventDefault();
                    this.removeDirection(direction);
                });

                // Éviter les doubles appuis contradictoires
                btn.addEventListener('touchcancel', () => {
                    this.removeDirection(direction);
                });
            });
        }

        addDirection(direction) {
            // Ajouter la direction et retirer l'opposée pour éviter les contradictions
            if (direction === 'up') {
                this.pressedDirections.add('up');
                this.pressedDirections.delete('down');
            } else if (direction === 'down') {
                this.pressedDirections.add('down');
                this.pressedDirections.delete('up');
            } else if (direction === 'left') {
                this.pressedDirections.add('left');
                this.pressedDirections.delete('right');
            } else if (direction === 'right') {
                this.pressedDirections.add('right');
                this.pressedDirections.delete('left');
            }
        }

        removeDirection(direction) {
            this.pressedDirections.delete(direction);
        }

        updateVelocityFromPressedDirections() {
            // Recalculer la vélocité basée sur les directions actuellement pressées
            if (this.pressedDirections.size === 0) {
                this.player.speedX = 0;
                this.player.speedY = 0;
            } else if (this.pressedDirections.size === 1) {
                // Une seule direction pressée
                const direction = Array.from(this.pressedDirections)[0];
                const directionMap = {
                    'up': {
                        x: 0,
                        y: -1
                    },
                    'down': {
                        x: 0,
                        y: 1
                    },
                    'left': {
                        x: -1,
                        y: 0
                    },
                    'right': {
                        x: 1,
                        y: 0
                    }
                };
                const dir = directionMap[direction];
                this.player.speedX = dir.x;
                this.player.speedY = dir.y;
            } else {
                // Plusieurs directions pressées en même temps (diagonale)
                // On ne change rien et on garde la dernière direction appuyée
                // C'est plus intuitif pour le joueur
            }
        }

        start() {
            this.gameRunning = true;
            this.finished = false;
            this.startTime = Date.now();
            // Démarrer la musique
            const music = document.getElementById('labyrinthMusic');
            if (music) {
                music.currentTime = 0;
                music.play().catch(err => console.log('Erreur lecture musique:', err));
            }
            this.loop();
        }

        updateCamera() {
            this.cameraX = this.player.x - CONFIG.VIEWPORT_WIDTH / 2;
            this.cameraY = this.player.y - CONFIG.VIEWPORT_HEIGHT / 2;

            this.cameraX = Math.max(0, Math.min(this.cameraX, CONFIG.WORLD_WIDTH - CONFIG.VIEWPORT_WIDTH));
            this.cameraY = Math.max(0, Math.min(this.cameraY, CONFIG.WORLD_HEIGHT - CONFIG.VIEWPORT_HEIGHT));
        }

        update() {
            if (!this.gameRunning) return;

            // Mettre à jour la vélocité basée sur les touches actuellement pressées
            this.updateVelocityFromPressedDirections();

            const newBounds = {
                x: this.player.x + this.player.speedX * this.player.speed - this.player.width / 2,
                y: this.player.y + this.player.speedY * this.player.speed - this.player.height / 2,
                width: this.player.width,
                height: this.player.height
            };

            if (!this.maze.checkCollision(newBounds)) {
                this.player.update();
            } else {
                // Collision : bloquer le déplacement mais ne pas annuler le boost
                // (l'utilisateur doit garder son boost jusqu'à expiration)
                this.player.speedX = 0;
                this.player.speedY = 0;
            }

            // Faire avancer le compte à rebours du boost chaque frame,
            // même si le joueur est immobile ou bloqué contre un mur.
            this.player.tickBoost();

            const playerBounds = this.player.getBounds();
            for (const boost of this.boosts) {
                if (boost.checkCollision(playerBounds)) {
                    this.player.applyBoost();
                    boost.collected = true;
                    // Jouer le bruitage du boost
                    const boostSound = document.getElementById('boostSound');
                    if (boostSound) {
                        boostSound.currentTime = 0;
                        boostSound.play().catch(err => console.log('Erreur lecture bruitage boost:', err));
                    }
                }
            }

            const exitBounds = this.maze.getExitBounds();
            if (!(
                    playerBounds.x + playerBounds.width < exitBounds.x ||
                    playerBounds.x > exitBounds.x + exitBounds.width ||
                    playerBounds.y + playerBounds.height < exitBounds.y ||
                    playerBounds.y > exitBounds.y + exitBounds.height
                )) {
                this.finish();
            }

            this.updateCamera();
        }

        draw() {
            // Fond terre marron global
            this.ctx.fillStyle = '#6B4423';
            this.ctx.fillRect(0, 0, CONFIG.VIEWPORT_WIDTH, CONFIG.VIEWPORT_HEIGHT);

            this.maze.draw(this.ctx, this.cameraX, this.cameraY);
            this.maze.drawExit(this.ctx, this.cameraX, this.cameraY);

            for (const boost of this.boosts) {
                const screenX = boost.x - this.cameraX;
                const screenY = boost.y - this.cameraY;

                if (screenX > -20 && screenX < CONFIG.VIEWPORT_WIDTH + 20 &&
                    screenY > -20 && screenY < CONFIG.VIEWPORT_HEIGHT + 20) {
                    boost.draw(this.ctx, this.cameraX, this.cameraY);
                }
            }

            const playerScreenX = this.player.x - this.cameraX;
            const playerScreenY = this.player.y - this.cameraY;
            drawPlayerSprite(this.ctx, playerScreenX, playerScreenY, this.player.boosted);

            this.updateUI();
        }

        updateUI() {
            if (!this.startTime) return;

            const elapsed = Math.floor((Date.now() - this.startTime) / 1000);
            const mins = Math.floor(elapsed / 60);
            const secs = elapsed % 60;
            const timeStr = `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;
            document.getElementById('timerDisplay').textContent = timeStr;

            const collectCount = this.boosts.filter(b => b.collected).length;
            document.getElementById('boostCounter').textContent = CONFIG.NUM_BOOSTS - collectCount;
        }

        calculateScore(timeSeconds) {
            // Score de base selon le temps
            // <= 2min (120s) : 15 pts, puis -1pt par tranche de 8s
            let base;
            if (timeSeconds <= CONFIG.MIN_TIME) {
                base = CONFIG.MAX_SCORE;
            } else {
                const excess = timeSeconds - CONFIG.MIN_TIME;
                const pointsLost = Math.floor(excess / CONFIG.POINT_LOSS_INTERVAL);
                base = Math.max(0, CONFIG.MAX_SCORE - pointsLost);
            }
            // Bonus : +1 point par boost collecté (15 boosts max = 15 pts bonus)
            const boostBonus = this.boosts.filter(b => b.collected).length;
            return base + boostBonus;
        }

        finish() {
            this.gameRunning = false;
            this.finished = true;
            // Arrêter la musique
            const music = document.getElementById('labyrinthMusic');
            if (music) {
                music.pause();
                music.currentTime = 0;
            }
            if (this.animationId) {
                cancelAnimationFrame(this.animationId);
            }

            const timeSeconds = Math.floor((Date.now() - this.startTime) / 1000);
            const score = this.calculateScore(timeSeconds);

            // Calculer base et bonus séparément pour affichage clair
            let baseScore;
            if (timeSeconds <= CONFIG.MIN_TIME) {
                baseScore = CONFIG.MAX_SCORE;
            } else {
                const excess = timeSeconds - CONFIG.MIN_TIME;
                const pointsLost = Math.floor(excess / CONFIG.POINT_LOSS_INTERVAL);
                baseScore = Math.max(0, CONFIG.MAX_SCORE - pointsLost);
            }
            const boostBonus = this.boosts.filter(b => b.collected).length;

            const mins = Math.floor(timeSeconds / 60);
            const secs = timeSeconds % 60;
            const timeStr = `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;

            document.getElementById('gameScreen').classList.remove('active');
            document.getElementById('finishScreen').classList.add('active');
            document.getElementById('finalTime').textContent = timeStr;
            document.getElementById('finalBaseScore').textContent = baseScore;
            document.getElementById('finalBoostScore').textContent = boostBonus > 0 ? `+${boostBonus}` : '0';
            document.getElementById('finalScore').textContent = score;

            // Afficher le score pendant SAVE_DELAY secondes avant de l'envoyer
            try {
                const delay = Number(CONFIG.SAVE_DELAY) || 10;
                let remaining = delay;

                // Nettoyer d'éventuels timers antérieurs
                if (this.reportIntervalId) clearInterval(this.reportIntervalId);
                if (this.reportTimeoutId) clearTimeout(this.reportTimeoutId);

                const countdownEl = document.getElementById('finalCountdown');
                const msgEl = document.getElementById('finalSaveMessage');
                if (countdownEl) countdownEl.textContent = String(remaining);
                if (msgEl) msgEl.style.display = '';

                this.reportIntervalId = setInterval(() => {
                    remaining--;
                    if (countdownEl) countdownEl.textContent = String(remaining);
                    if (remaining <= 0) {
                        clearInterval(this.reportIntervalId);
                        this.reportIntervalId = null;
                    }
                }, 1000);

                this.reportTimeoutId = setTimeout(() => {
                    // Arrêter le timer si nécessaire et envoyer
                    if (this.reportIntervalId) {
                        clearInterval(this.reportIntervalId);
                        this.reportIntervalId = null;
                    }
                    if (msgEl) msgEl.textContent = '📤 Envoi du résultat...';
                    this.reportResult(score, timeSeconds, baseScore, boostBonus);
                }, delay * 1000);
            } catch (e) {
                // En cas d'erreur, envoyer immédiatement
                this.reportResult(score, timeSeconds, baseScore, boostBonus);
            }
        }

        reportResult(score, timeSeconds, baseScore, boostBonus) {
            // Envoyer le résultat au endpoint spécifique mini_1_submit.php
            const payload = {
                csrf: '<?php echo $csrf ?>',
                mini_id: <?php echo intval($mini_id); ?>,
                game_id: <?php echo ($game_id !== null ? intval($game_id) : 'null'); ?>,
                score: score,
                time: timeSeconds,
                data: {
                    baseScore: baseScore,
                    boostCount: boostBonus,
                    boostPoints: boostBonus,
                    totalScore: score,
                    maze: 'corn-maze'
                }
            };

            // disable UI while sending
            const btns = document.querySelectorAll('button');
            btns.forEach(b => b.disabled = true);

            fetch('mini_1_submit.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            }).then(r => {
                const ct = r.headers.get('content-type');
                if (ct && ct.indexOf('application/json') !== -1) return r.json();
                throw new Error(`Server error (${r.status}) - non-JSON response`);
            }).then(json => {
                if (json && json.ok) {
                    // rediriger vers l'accueil (laisser l'utilisateur voir l'écran final)
                    window.location.href = 'home.php';
                } else {
                    alert('Erreur lors de l\'enregistrement du résultat : ' + (json.error || 'inconnue'));
                    btns.forEach(b => b.disabled = false);
                }
            }).catch(err => {
                console.error(err);
                alert('Erreur réseau ou format de réponse invalide: ' + err.message);
                btns.forEach(b => b.disabled = false);
            });
        }

        loop() {
            this.update();
            this.draw();
            if (this.gameRunning) {
                this.animationId = requestAnimationFrame(() => this.loop());
            }
        }
    }

    // ====== INITIALISATION ======
    let game = null;

    document.getElementById('startBtn').addEventListener('click', async () => {
        await loadSprites();

        document.getElementById('startScreen').classList.remove('active');
        document.getElementById('gameScreen').classList.add('active');
        game = new Game();
        game.start();
    });
</script>