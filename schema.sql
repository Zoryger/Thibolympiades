-- phpMyAdmin SQL Dump
-- version 4.9.0.1
-- https://www.phpmyadmin.net/
--
-- Hôte : sql200.infinityfree.com
-- Généré le :  lun. 11 mai 2026 à 11:16
-- Version du serveur :  11.4.10-MariaDB
-- Version de PHP :  7.2.22

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de données :  `if0_39973869_Thibolympiade`
--

-- --------------------------------------------------------

--
-- Structure de la table `blind_answers`
--

CREATE TABLE `blind_answers` (
  `id` int(10) UNSIGNED NOT NULL,
  `game_id` int(10) UNSIGNED DEFAULT NULL,
  `mini_id` int(10) UNSIGNED NOT NULL,
  `excerpt_num` int(10) UNSIGNED NOT NULL,
  `player_id` int(10) UNSIGNED NOT NULL,
  `answer_text` varchar(500) DEFAULT NULL,
  `is_correct` tinyint(1) NOT NULL DEFAULT 0,
  `position` int(10) UNSIGNED DEFAULT NULL,
  `response_ms` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `blind_excerpts`
--

CREATE TABLE `blind_excerpts` (
  `id` int(10) UNSIGNED NOT NULL,
  `mini_id` int(10) UNSIGNED NOT NULL,
  `excerpt_num` int(10) UNSIGNED NOT NULL,
  `title` varchar(255) NOT NULL,
  `catego` enum('Musique','Film','Serie','Anime','Dessin Anime','Disney','Pub/TV','Jeu Video') NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `games`
--

CREATE TABLE `games` (
  `id` int(10) UNSIGNED NOT NULL,
  `title` varchar(150) NOT NULL,
  `player_ids` text NOT NULL,
  `active` tinyint(1) DEFAULT NULL,
  `OrdreGame` varchar(64) NOT NULL,
  `OrdreValide` varchar(64) NOT NULL,
  `OrdreActuel` int(11) NOT NULL,
  `created_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `game_results`
--

CREATE TABLE `game_results` (
  `id` int(10) UNSIGNED NOT NULL,
  `game_id` int(10) UNSIGNED DEFAULT NULL,
  `mini_id` int(10) UNSIGNED NOT NULL,
  `player_id` int(10) UNSIGNED NOT NULL,
  `score` int(11) DEFAULT NULL,
  `data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL
) ;

-- --------------------------------------------------------

--
-- Structure de la table `mini6_validations`
--

CREATE TABLE `mini6_validations` (
  `id` int(10) UNSIGNED NOT NULL,
  `game_id` int(10) UNSIGNED NOT NULL,
  `team` char(1) NOT NULL COMMENT 'A ou B',
  `task_id` tinyint(3) UNSIGNED NOT NULL COMMENT '0..9 — index de la liste d''objets',
  `player_id` int(10) UNSIGNED NOT NULL,
  `player_name` varchar(80) NOT NULL DEFAULT '',
  `validated_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `mini7_answers`
--

CREATE TABLE `mini7_answers` (
  `id` int(11) NOT NULL,
  `game_id` int(11) NOT NULL,
  `mini_id` int(11) NOT NULL,
  `word_index` int(11) NOT NULL,
  `player_id` int(11) NOT NULL,
  `answer` varchar(255) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=MyISAM DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Structure de la table `mini7_results`
--

CREATE TABLE `mini7_results` (
  `id` int(11) NOT NULL,
  `game_id` int(11) NOT NULL,
  `mini_id` int(11) NOT NULL,
  `player_id` int(11) NOT NULL,
  `points` int(11) NOT NULL,
  `created_at` datetime DEFAULT current_timestamp()
) ENGINE=MyISAM DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Structure de la table `mini9_drawings`
--

CREATE TABLE `mini9_drawings` (
  `id` int(11) NOT NULL,
  `game_id` int(11) NOT NULL,
  `team_num` int(11) NOT NULL,
  `player_idx` int(11) NOT NULL,
  `drawing_data` longblob DEFAULT NULL,
  `word` varchar(255) DEFAULT NULL,
  `submitted_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `mini9_teams`
--

CREATE TABLE `mini9_teams` (
  `id` int(11) NOT NULL,
  `game_id` int(11) NOT NULL,
  `team_num` int(11) NOT NULL,
  `round` int(11) DEFAULT 0,
  `state` varchar(50) DEFAULT 'choosing',
  `word` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `mini9_team_members`
--

CREATE TABLE `mini9_team_members` (
  `id` int(11) NOT NULL,
  `game_id` int(11) NOT NULL,
  `team_num` int(11) NOT NULL,
  `player_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `mini9_team_order`
--

CREATE TABLE `mini9_team_order` (
  `id` int(11) NOT NULL,
  `game_id` int(11) NOT NULL,
  `team_num` int(11) NOT NULL,
  `round` int(11) NOT NULL,
  `player_id` int(11) NOT NULL,
  `position` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `mini10_grids`
--

CREATE TABLE `mini10_grids` (
  `id` int(11) NOT NULL,
  `game_id` int(11) NOT NULL,
  `team_num` int(11) NOT NULL,
  `cell_x` int(11) NOT NULL COMMENT 'Colonne (0-11)',
  `cell_y` int(11) NOT NULL COMMENT 'Ligne (0-11)',
  `status` varchar(20) NOT NULL DEFAULT 'empty' COMMENT 'empty, ship, hit, sunk',
  `ship_id` int(11) DEFAULT NULL COMMENT 'ID du navire (1=Corvette, 2=Frégate, 3=Cuirassé)',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='État de chaque cellule de grille';

-- --------------------------------------------------------

--
-- Structure de la table `mini10_players`
--

CREATE TABLE `mini10_players` (
  `id` int(11) NOT NULL,
  `game_id` int(11) NOT NULL,
  `team_num` int(11) NOT NULL,
  `player_id` int(11) NOT NULL,
  `role` varchar(20) NOT NULL COMMENT 'amiral ou artilleur',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Rôles des joueurs dans chaque équipe';

-- --------------------------------------------------------

--
-- Structure de la table `mini10_repairs`
--

CREATE TABLE `mini10_repairs` (
  `id` int(11) NOT NULL,
  `game_id` int(11) NOT NULL,
  `team_num` int(11) NOT NULL,
  `ship_id` int(11) NOT NULL COMMENT 'Navire réparé',
  `round` int(11) DEFAULT NULL COMMENT 'Tour auquel la réparation a eu lieu',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Log des réparations effectuées';

-- --------------------------------------------------------

--
-- Structure de la table `mini10_ships`
--

CREATE TABLE `mini10_ships` (
  `id` int(11) NOT NULL,
  `game_id` int(11) NOT NULL,
  `team_num` int(11) NOT NULL,
  `ship_id` int(11) NOT NULL COMMENT '1=Corvette(2), 2=Frégate(3), 3=Cuirassé(4)',
  `length` int(11) NOT NULL COMMENT 'Longueur du navire',
  `start_x` int(11) NOT NULL COMMENT 'Position X initiale',
  `start_y` int(11) NOT NULL COMMENT 'Position Y initiale',
  `direction` varchar(1) NOT NULL COMMENT 'h=horizontal, v=vertical',
  `hp` int(11) NOT NULL COMMENT 'Points de vie restants',
  `status` varchar(20) DEFAULT 'alive' COMMENT 'alive, sunk',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `last_move_round` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Positions et état des navires';

-- --------------------------------------------------------

--
-- Structure de la table `mini10_shots`
--

CREATE TABLE `mini10_shots` (
  `id` int(11) NOT NULL,
  `game_id` int(11) NOT NULL,
  `round` int(11) NOT NULL COMMENT 'Numéro du tour',
  `team_num` int(11) NOT NULL COMMENT 'Équipe qui a tiré',
  `target_x` int(11) NOT NULL COMMENT 'Case X visée',
  `target_y` int(11) NOT NULL COMMENT 'Case Y visée',
  `result` varchar(20) NOT NULL COMMENT 'miss, hit, sunk',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `target_team` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Log des tirs effectués';

-- --------------------------------------------------------

--
-- Structure de la table `mini10_state`
--

CREATE TABLE `mini10_state` (
  `game_id` int(11) NOT NULL,
  `phase` varchar(20) DEFAULT 'setup',
  `current_round` int(11) DEFAULT 0,
  `last_update` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `mini10_sunk`
--

CREATE TABLE `mini10_sunk` (
  `id` int(11) NOT NULL,
  `game_id` int(11) NOT NULL,
  `ship_id` int(11) NOT NULL,
  `team_num` int(11) NOT NULL COMMENT 'Équipe propriétaire du navire coulé',
  `round` int(11) NOT NULL COMMENT 'Tour où le navire a coulé',
  `teams_hit_together` varchar(255) DEFAULT NULL COMMENT 'JSON: [1,2] si 2 équipes ont tiré dessus au même moment',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Navires coulés et qui les a coulés';

-- --------------------------------------------------------

--
-- Structure de la table `mini10_teams`
--

CREATE TABLE `mini10_teams` (
  `id` int(11) NOT NULL,
  `game_id` int(11) NOT NULL,
  `team_num` int(11) NOT NULL,
  `phase` varchar(50) DEFAULT 'setup' COMMENT 'setup, placing, shooting, defense, finished',
  `repairs_bonus` int(11) DEFAULT 0 COMMENT 'Bonus de réparation (1 par navire ennemi coulé)',
  `last_action` timestamp NULL DEFAULT NULL COMMENT 'Dernière action effectuée',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Équipes de bataille navale';

-- --------------------------------------------------------

--
-- Structure de la table `mini_game`
--

CREATE TABLE `mini_game` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `game_type` set('Mobile','Musique','Extérieur','Equipe') DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `orientation_coordonee`
--

CREATE TABLE `orientation_coordonee` (
  `id` int(11) NOT NULL,
  `zone_num` int(11) NOT NULL,
  `latitude` decimal(18,16) NOT NULL,
  `longitude` decimal(18,16) NOT NULL,
  `directions` text NOT NULL,
  `objet_nom` varchar(100) NOT NULL,
  `panneau_image` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `players`
--

CREATE TABLE `players` (
  `id` int(10) UNSIGNED NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `sexe` enum('M','F') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_admin` tinyint(1) NOT NULL DEFAULT 0,
  `is_test_account` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `score`
--

CREATE TABLE `score` (
  `ID` int(11) NOT NULL,
  `ID_game` int(11) NOT NULL,
  `ID_player` int(11) NOT NULL,
  `score` int(11) NOT NULL,
  `jeuFini` varchar(64) NOT NULL
) ENGINE=MyISAM DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;

-- --------------------------------------------------------

--
-- Structure de la table `vote_answers`
--

CREATE TABLE `vote_answers` (
  `id` int(10) UNSIGNED NOT NULL,
  `game_id` int(10) UNSIGNED DEFAULT NULL,
  `mini_id` int(10) UNSIGNED NOT NULL,
  `phrase_id` int(10) UNSIGNED NOT NULL,
  `player_id` int(10) UNSIGNED NOT NULL,
  `chosen_player_id` int(10) UNSIGNED NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure de la table `vote_completion`
--

CREATE TABLE `vote_completion` (
  `id` int(11) NOT NULL,
  `game_id` int(11) NOT NULL,
  `mini_id` int(11) NOT NULL,
  `player_id` int(11) NOT NULL,
  `completed_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `vote_finalize`
--

CREATE TABLE `vote_finalize` (
  `id` int(11) NOT NULL,
  `game_id` int(11) NOT NULL,
  `mini_id` int(11) NOT NULL,
  `player_id` int(11) NOT NULL,
  `finalized_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Structure de la table `vote_phrases`
--

CREATE TABLE `vote_phrases` (
  `id` int(10) UNSIGNED NOT NULL,
  `mini_id` int(10) UNSIGNED NOT NULL,
  `text` varchar(512) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Index pour les tables déchargées
--

--
-- Index pour la table `blind_answers`
--
ALTER TABLE `blind_answers`
  ADD PRIMARY KEY (`id`),
  ADD KEY `mini_id` (`mini_id`),
  ADD KEY `player_id` (`player_id`),
  ADD KEY `game_id` (`game_id`),
  ADD KEY `excerpt_num` (`excerpt_num`);

--
-- Index pour la table `blind_excerpts`
--
ALTER TABLE `blind_excerpts`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `mini_excerpt_unique` (`mini_id`,`excerpt_num`),
  ADD KEY `mini_id` (`mini_id`);

--
-- Index pour la table `games`
--
ALTER TABLE `games`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `mini6_validations`
--
ALTER TABLE `mini6_validations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_game_task_player` (`game_id`,`task_id`,`player_id`),
  ADD KEY `idx_game_id` (`game_id`);

--
-- Index pour la table `mini7_answers`
--
ALTER TABLE `mini7_answers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_answer` (`game_id`,`mini_id`,`word_index`,`player_id`);

--
-- Index pour la table `mini7_results`
--
ALTER TABLE `mini7_results`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `mini9_drawings`
--
ALTER TABLE `mini9_drawings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `game_id` (`game_id`,`team_num`,`player_idx`);

--
-- Index pour la table `mini9_teams`
--
ALTER TABLE `mini9_teams`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `game_id` (`game_id`,`team_num`);

--
-- Index pour la table `mini9_team_members`
--
ALTER TABLE `mini9_team_members`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `game_id` (`game_id`,`team_num`,`player_id`);

--
-- Index pour la table `mini9_team_order`
--
ALTER TABLE `mini9_team_order`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `game_id` (`game_id`,`team_num`,`round`,`player_id`);

--
-- Index pour la table `mini10_grids`
--
ALTER TABLE `mini10_grids`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_game_team_cell` (`game_id`,`team_num`,`cell_x`,`cell_y`),
  ADD KEY `idx_game_team` (`game_id`,`team_num`),
  ADD KEY `idx_status` (`status`);

--
-- Index pour la table `mini10_players`
--
ALTER TABLE `mini10_players`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_game_team_player` (`game_id`,`team_num`,`player_id`),
  ADD KEY `idx_game_id` (`game_id`),
  ADD KEY `idx_player_id` (`player_id`);

--
-- Index pour la table `mini10_repairs`
--
ALTER TABLE `mini10_repairs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_game_team` (`game_id`,`team_num`),
  ADD KEY `idx_ship` (`ship_id`);

--
-- Index pour la table `mini10_ships`
--
ALTER TABLE `mini10_ships`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_game_team_ship` (`game_id`,`team_num`,`ship_id`),
  ADD KEY `idx_game_team` (`game_id`,`team_num`),
  ADD KEY `idx_status` (`status`);

--
-- Index pour la table `mini10_shots`
--
ALTER TABLE `mini10_shots`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_game_round` (`game_id`,`round`),
  ADD KEY `idx_result` (`result`);

--
-- Index pour la table `mini10_state`
--
ALTER TABLE `mini10_state`
  ADD PRIMARY KEY (`game_id`);

--
-- Index pour la table `mini10_sunk`
--
ALTER TABLE `mini10_sunk`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_game` (`game_id`),
  ADD KEY `idx_team` (`team_num`);

--
-- Index pour la table `mini10_teams`
--
ALTER TABLE `mini10_teams`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_game_team` (`game_id`,`team_num`),
  ADD KEY `idx_game_id` (`game_id`);

--
-- Index pour la table `mini_game`
--
ALTER TABLE `mini_game`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `orientation_coordonee`
--
ALTER TABLE `orientation_coordonee`
  ADD PRIMARY KEY (`id`);

--
-- Index pour la table `players`
--
ALTER TABLE `players`
  ADD PRIMARY KEY (`id`),
  ADD KEY `first_name` (`first_name`,`last_name`);

--
-- Index pour la table `score`
--
ALTER TABLE `score`
  ADD PRIMARY KEY (`ID`);

--
-- Index pour la table `vote_answers`
--
ALTER TABLE `vote_answers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `u_vote` (`mini_id`,`phrase_id`,`player_id`),
  ADD KEY `phrase_id` (`phrase_id`),
  ADD KEY `chosen_player_id` (`chosen_player_id`),
  ADD KEY `player_id` (`player_id`);

--
-- Index pour la table `vote_completion`
--
ALTER TABLE `vote_completion`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_completion` (`game_id`,`mini_id`,`player_id`),
  ADD KEY `idx_game_mini` (`game_id`,`mini_id`),
  ADD KEY `idx_player` (`player_id`);

--
-- Index pour la table `vote_finalize`
--
ALTER TABLE `vote_finalize`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_finalize` (`game_id`,`mini_id`,`player_id`),
  ADD KEY `idx_game_mini` (`game_id`,`mini_id`),
  ADD KEY `idx_player` (`player_id`);

--
-- Index pour la table `vote_phrases`
--
ALTER TABLE `vote_phrases`
  ADD PRIMARY KEY (`id`),
  ADD KEY `mini_id` (`mini_id`);

--
-- AUTO_INCREMENT pour les tables déchargées
--

--
-- AUTO_INCREMENT pour la table `blind_answers`
--
ALTER TABLE `blind_answers`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `blind_excerpts`
--
ALTER TABLE `blind_excerpts`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `games`
--
ALTER TABLE `games`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `game_results`
--
ALTER TABLE `game_results`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `mini6_validations`
--
ALTER TABLE `mini6_validations`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `mini7_answers`
--
ALTER TABLE `mini7_answers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `mini7_results`
--
ALTER TABLE `mini7_results`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `mini9_drawings`
--
ALTER TABLE `mini9_drawings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `mini9_teams`
--
ALTER TABLE `mini9_teams`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `mini9_team_members`
--
ALTER TABLE `mini9_team_members`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `mini9_team_order`
--
ALTER TABLE `mini9_team_order`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `mini10_grids`
--
ALTER TABLE `mini10_grids`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `mini10_players`
--
ALTER TABLE `mini10_players`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `mini10_repairs`
--
ALTER TABLE `mini10_repairs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `mini10_ships`
--
ALTER TABLE `mini10_ships`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `mini10_shots`
--
ALTER TABLE `mini10_shots`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `mini10_sunk`
--
ALTER TABLE `mini10_sunk`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `mini10_teams`
--
ALTER TABLE `mini10_teams`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `mini_game`
--
ALTER TABLE `mini_game`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `orientation_coordonee`
--
ALTER TABLE `orientation_coordonee`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `players`
--
ALTER TABLE `players`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `score`
--
ALTER TABLE `score`
  MODIFY `ID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `vote_answers`
--
ALTER TABLE `vote_answers`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `vote_completion`
--
ALTER TABLE `vote_completion`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `vote_finalize`
--
ALTER TABLE `vote_finalize`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT pour la table `vote_phrases`
--
ALTER TABLE `vote_phrases`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
