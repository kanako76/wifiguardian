<?php
require_once __DIR__ . '/config.php';
requireLogin();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WiFi Guardian</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <div class="app-container">
        <!-- Sidebar -->
        <nav class="sidebar">
            <div class="sidebar-brand">
                <h1>&#128737; <span>WiFi Guardian</span></h1>
                <p>Controle parental</p>
            </div>
            <div class="nav-item active" data-page="dashboard">
                <span class="icon">&#127968;</span>
                <span>Tableau de bord</span>
            </div>
            <div class="nav-item" data-page="devices">
                <span class="icon">&#128241;</span>
                <span>Appareils</span>
            </div>
            <div class="nav-item" data-page="rules">
                <span class="icon">&#9200;</span>
                <span>Regles</span>
            </div>
            <div class="nav-item" data-page="overrides">
                <span class="icon">&#128275;</span>
                <span>Exceptions</span>
            </div>
            <div class="nav-item" data-page="logs">
                <span class="icon">&#128196;</span>
                <span>Historique</span>
            </div>
            <div class="sidebar-footer">
                <a href="login.php?logout=1">Deconnexion</a>
            </div>
        </nav>

        <!-- Main content -->
        <main class="main-content">

            <!-- Dashboard Page -->
            <div class="page active" id="page-dashboard">
                <h2 class="page-title">Tableau de bord</h2>
                <div id="curfew-banner" class="curfew-banner inactive">
                    <span class="banner-icon">&#9989;</span>
                    <div class="banner-text">
                        <strong id="curfew-status-text">Chargement...</strong>
                        <span id="curfew-next-text"></span>
                    </div>
                    <span id="server-time" style="font-size:20px;font-weight:700;color:var(--text-muted)"></span>
                </div>
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-value primary" id="stat-total">-</div>
                        <div class="stat-label">Appareils</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value" style="color:var(--purple)" id="stat-enfants">-</div>
                        <div class="stat-label">Enfants</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value danger" id="stat-blocked">-</div>
                        <div class="stat-label">Bloques</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value success" id="stat-online">-</div>
                        <div class="stat-label">En ligne</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value warning" id="stat-overrides">-</div>
                        <div class="stat-label">Exceptions</div>
                    </div>
                </div>
                <div class="card">
                    <div class="card-title">Dernieres actions</div>
                    <div id="recent-logs">
                        <div class="empty-state"><p>Chargement...</p></div>
                    </div>
                </div>
            </div>

            <!-- Devices Page -->
            <div class="page" id="page-devices">
                <h2 class="page-title">Appareils</h2>
                <div class="toolbar">
                    <input type="text" id="device-search" placeholder="Rechercher..." style="background:var(--bg-input);border:1px solid var(--border);color:var(--text);padding:8px 12px;border-radius:6px;font-size:13px;width:200px;">
                    <select id="device-filter-profile" class="profile-select">
                        <option value="">Tous les profils</option>
                        <option value="enfant">Enfants</option>
                        <option value="parent">Parents</option>
                        <option value="autre">Autres</option>
                        <option value="ignore">Ignores</option>
                    </select>
                    <span class="spacer"></span>
                    <span id="device-count" style="font-size:12px;color:var(--text-muted)"></span>
                    <span class="spacer"></span>
                    <button class="btn btn-ghost btn-sm" onclick="loadDevices()" title="Rafraichir">&#128260; Rafraichir</button>
                </div>
                <div class="card">
                    <div class="card-title">Appareils actifs <span id="recent-count" style="font-weight:400;color:var(--text-dim)"></span></div>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th style="width:30px"></th>
                                    <th>Nom</th>
                                    <th>MAC</th>
                                    <th>Constructeur</th>
                                    <th>Profil</th>
                                    <th>Statut</th>
                                    <th>En ligne</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="devices-table-body">
                                <tr><td colspan="8" class="empty-state">Chargement...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <!-- Stale devices (not seen in 30 days) -->
                <div id="stale-section" style="display:none">
                    <div class="stale-header" style="display:flex;align-items:center;gap:10px;margin:16px 0 8px;cursor:pointer" onclick="toggleStale()">
                        <span id="stale-toggle-icon" style="font-size:12px;color:var(--text-dim)">&#9654;</span>
                        <span style="font-size:13px;color:var(--text-muted)">Anciens appareils <span id="stale-count" style="color:var(--text-dim)"></span></span>
                        <span class="spacer"></span>
                        <button class="btn btn-ghost btn-sm" onclick="event.stopPropagation();bulkIgnoreStale()">Tout ignorer</button>
                    </div>
                    <div class="card" id="stale-card" style="display:none;opacity:0.6">
                        <div class="table-wrapper">
                            <table>
                                <thead>
                                    <tr>
                                        <th style="width:30px"></th>
                                        <th>Nom</th>
                                        <th>MAC</th>
                                        <th>Constructeur</th>
                                        <th>Profil</th>
                                        <th>Derniere activite</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="stale-table-body"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Rules Page -->
            <div class="page" id="page-rules">
                <h2 class="page-title">Regles de couvre-feu</h2>
                <div class="card" style="margin-bottom:20px">
                    <div class="card-title">Nouvelle regle</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Jour</label>
                            <select id="rule-day">
                                <option value="all">Tous les jours</option>
                                <option value="mon">Lundi</option>
                                <option value="tue">Mardi</option>
                                <option value="wed">Mercredi</option>
                                <option value="thu">Jeudi</option>
                                <option value="fri">Vendredi</option>
                                <option value="sat">Samedi</option>
                                <option value="sun">Dimanche</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Debut blocage</label>
                            <input type="time" id="rule-start" value="21:00">
                        </div>
                        <div class="form-group">
                            <label>Fin blocage</label>
                            <input type="time" id="rule-end" value="07:00">
                        </div>
                        <button class="btn btn-primary" onclick="createRule()">Ajouter</button>
                    </div>
                </div>
                <div class="card">
                    <div class="card-title">Regles actives</div>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th>Jour</th>
                                    <th>Blocage</th>
                                    <th>Statut</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="rules-table-body">
                                <tr><td colspan="4" class="empty-state">Chargement...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Overrides Page -->
            <div class="page" id="page-overrides">
                <h2 class="page-title">Exceptions</h2>
                <div class="card" style="margin-bottom:20px">
                    <div class="card-title">Nouvelle exception</div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Appareil</label>
                            <select id="override-device"></select>
                        </div>
                        <div class="form-group">
                            <label>Action</label>
                            <select id="override-action">
                                <option value="unblock">Debloquer</option>
                                <option value="block">Bloquer</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Jusqu'a</label>
                            <input type="datetime-local" id="override-until">
                        </div>
                        <div class="form-group">
                            <label>Raison</label>
                            <input type="text" id="override-reason" placeholder="Ex: soiree film">
                        </div>
                        <button class="btn btn-primary" onclick="createOverride()">Creer</button>
                    </div>
                </div>
                <div class="card">
                    <div class="card-title">Exceptions actives</div>
                    <div id="overrides-list">
                        <div class="empty-state"><div class="empty-icon">&#128275;</div><p>Aucune exception active</p></div>
                    </div>
                </div>
            </div>

            <!-- Logs Page -->
            <div class="page" id="page-logs">
                <h2 class="page-title">Historique</h2>
                <div class="toolbar">
                    <select id="log-filter-action" class="profile-select">
                        <option value="">Toutes actions</option>
                        <option value="block">Blocage</option>
                        <option value="unblock">Deblocage</option>
                        <option value="sync">Sync</option>
                        <option value="override">Exception</option>
                        <option value="error">Erreur</option>
                    </select>
                    <input type="date" id="log-date-from" style="background:var(--bg-input);border:1px solid var(--border);color:var(--text);padding:6px 10px;border-radius:6px;font-size:12px;">
                    <input type="date" id="log-date-to" style="background:var(--bg-input);border:1px solid var(--border);color:var(--text);padding:6px 10px;border-radius:6px;font-size:12px;">
                    <button class="btn btn-ghost btn-sm" onclick="loadLogs()">Filtrer</button>
                    <span class="spacer"></span>
                    <span id="log-count" style="font-size:12px;color:var(--text-muted)"></span>
                </div>
                <div class="card">
                    <div id="logs-list">
                        <div class="empty-state">Chargement...</div>
                    </div>
                </div>
                <div style="text-align:center;margin-top:12px">
                    <button class="btn btn-ghost btn-sm" id="logs-load-more" style="display:none" onclick="loadMoreLogs()">Charger plus</button>
                </div>
            </div>

        </main>
    </div>

    <!-- Override Modal (quick action from devices page) -->
    <div class="modal-overlay" id="modal-quick-override">
        <div class="modal">
            <h3 id="modal-override-title">Action rapide</h3>
            <div class="form-group" style="margin-bottom:12px">
                <label>Duree</label>
                <select id="quick-override-duration">
                    <option value="30">30 minutes</option>
                    <option value="60">1 heure</option>
                    <option value="120">2 heures</option>
                    <option value="custom">Personnalise...</option>
                </select>
            </div>
            <div class="form-group" id="quick-override-custom-group" style="display:none;margin-bottom:12px">
                <label>Jusqu'a</label>
                <input type="datetime-local" id="quick-override-custom">
            </div>
            <div class="form-group" style="margin-bottom:0">
                <label>Raison (optionnel)</label>
                <input type="text" id="quick-override-reason" placeholder="Ex: devoirs, film...">
            </div>
            <div class="modal-actions">
                <button class="btn btn-ghost" onclick="closeModal()">Annuler</button>
                <button class="btn btn-primary" id="modal-override-confirm">Confirmer</button>
            </div>
        </div>
    </div>

    <!-- Rename Modal -->
    <div class="modal-overlay" id="modal-rename">
        <div class="modal">
            <h3>Renommer l'appareil</h3>
            <div class="form-group" style="margin-bottom:0">
                <label>Nom</label>
                <input type="text" id="rename-input" placeholder="Ex: iPad de Marie">
            </div>
            <div class="modal-actions">
                <button class="btn btn-ghost" onclick="closeModal()">Annuler</button>
                <button class="btn btn-primary" id="modal-rename-confirm">Renommer</button>
            </div>
        </div>
    </div>

    <div class="toast-container" id="toast-container"></div>

    <script src="assets/app.js"></script>
</body>
</html>
