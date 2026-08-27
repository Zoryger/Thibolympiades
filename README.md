# Thibolympiade

A web-based multi-player mini-game platform designed for organizing competitive gaming events with real-time scoring, team management, and dynamic game distribution.

## Overview

Thibolympiade is a PHP/MySQL application that enables event organizers to manage multiple rounds of mini-games for teams or individuals. The platform handles player authentication, game state management, real-time scoring, and result aggregation across 10 different mini-games.

**Key Features:**
- 10 unique mini-games with varying mechanics (strategy, speed, puzzle-solving)
- Real-time score tracking and team standings
- Centralized game administration dashboard
- Session-based player authentication
- CSRF-protected form submissions
- Responsive mobile-first UI

## Technology Stack

- **Backend:** PHP 7.4+ with PDO for database abstraction
- **Database:** MySQL 5.7+ (tested with InfinityFree's managed MySQL)
- **Frontend:** HTML5, CSS3, vanilla JavaScript
- **Security:** CSRF tokens, prepared statements, input validation, secure session handling

## Project Structure

```
htdocs/
├── index.php                 # Login page
├── home.php                  # Player dashboard
├── admin.php                 # Administration interface
├── play_minigame.php         # Game dispatcher
├── config.php                # Centralized configuration
├── logout.php                # Session termination
│
├── mini_games/               # Mini-game implementations
│   ├── mini_1.php           # Maze game (Labyrinth)
│   ├── mini_2.php           # Blind test (Music)
│   ├── mini_3.php           # Liar's poker (Dice game)
│   ├── mini_4.php           # Voting game
│   ├── mini_5.php           # Treasure hunt
│   ├── mini_6.php           # Object scavenger hunt
│   ├── mini_7.php           # Mime game
│   ├── mini_8.php           # Stroop effect color game
│   ├── mini_9.php           # Telephone/Whispers game
│   └── mini_10.php          # Battleship game
│
├── mini_*_submit.php         # API endpoints for game results
├── mini_*_completion.php     # Game state handlers
├── mini_*_finalize.php       # Round completion handlers
│
├── media/                    # Game assets
│   ├── blind/               # Music files for mini_2
│   ├── musique/             # Sound effects
│   ├── sprite/              # Game graphics
│   └── zone/                # Map resources
│
├── style.css                # Shared stylesheet
├── .env             # Environment variables template
├── .gitignore               # Git exclusions
└── README.md                # This file
```

## Security Features

### Implemented Security Measures

- **Centralized Configuration:** Database credentials stored in `.env` file (not in version control)
- **Environment-based Settings:** Support for development vs. production configurations
- **Prepared Statements:** All database queries use PDO prepared statements to prevent SQL injection
- **Session Management:** 
  - Secure session cookies with HTTPOnly and SameSite policies
  - Session validation on protected pages
  - Automatic redirect to login for unauthenticated requests
- **CSRF Protection:** Token-based CSRF prevention on state-changing operations
- **Input Validation:** 
  - Type casting for numeric inputs
  - String trimming and length validation
  - JSON validation for complex data
- **Error Handling:** Errors logged to server, vague messages shown to users
- **HTTP Security Headers:** X-Content-Type-Options, X-Frame-Options, X-XSS-Protection

### Recommended Security Improvements

For production deployment, consider implementing:

1. **Stronger Authentication:**
   - Password-based authentication instead of name-only login
   - Password hashing with bcrypt or Argon2
   - Two-factor authentication (2FA) for admin accounts

2. **Authorization Controls:**
   - Role-based access control (RBAC)
   - Per-game authorization checks
   - Audit logging for admin actions

3. **Rate Limiting:**
   - Throttle login attempts
   - Limit API endpoint requests
   - Prevent brute-force attacks

4. **Monitoring & Logging:**
   - Structured logging of security events
   - Failed login tracking
   - Unusual activity detection

5. **Data Protection:**
   - Encrypt sensitive data in database (game results, personal info)
   - HTTPS/TLS for all connections
   - Database backups and disaster recovery

## Game Mechanics

Each mini-game tracks:
- **Player ID:** Who played
- **Mini ID:** Which game (1-10)
- **Score:** Points earned
- **Duration:** Time taken
- **Game ID:** Which competitive session (optional)

Results are stored in `game_results` table for later analysis and ranking.

## API Endpoints

### Player Management
- `POST /index.php` - Authenticate player
- `GET /logout.php` - Terminate session

### Game Management
- `GET /home.php` - View active games
- `GET /play_minigame.php?mini_id=X&game_id=Y` - Load mini-game

### Admin Functions
- `GET /admin.php` - Access administration dashboard

### Mini-Game Submissions
- `POST /mini_*_submit.php` - Submit game results (JSON API)

All API endpoints require:
- Valid session (except login)
- CSRF token for state-changing operations
- Proper input validation


### Database Schema

See `schema.sql` (if provided) or contact the development team for complete schema documentation.


## Contact

For questions, bug reports, or feature requests, please contact the development team or open an issue on the project repository.

---

**Last Updated:** May 2026  
**Version:** 1.0  
**Status:** Stable for event use
