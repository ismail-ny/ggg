<template>
  <!-- ================================================================
       DashboardView.vue — Tableau de bord : liste des projets + membres
       ================================================================ -->
  <div class="dashboard-page">

    <!-- ── Navbar ─────────────────────────────────────────────────── -->
    <nav class="navbar">
      <div class="navbar-brand">
        <span class="logo-icon">⚡</span>
        <span class="logo-text">KanbanApp</span>
      </div>
      <div class="navbar-right">
        <!-- Onglets -->
        <div class="tab-switcher">
          <!-- Projets visible pour tout le monde -->
          <button
            :class="['tab-btn', activeTab === 'projects' ? 'tab-active' : '']"
            @click="switchTab('projects')"
          >📋 Projets</button>
          
          <button v-if="authStore.isAdmin"
            :class="['tab-btn', activeTab === 'all_tasks' ? 'tab-active' : '']"
            @click="switchTab('all_tasks')"
          >🌍 Toutes les Tâches</button>

          <button
            :class="['tab-btn', activeTab === 'my_tasks' ? 'tab-active' : '']"
            @click="switchTab('my_tasks')"
          >🎯 Mes Tâches</button>

          <button v-if="authStore.isAdmin"
            :class="['tab-btn', activeTab === 'members' ? 'tab-active' : '']"
            @click="switchTab('members')"
          >👥 Membres</button>

          <button v-if="authStore.isAdmin"
            :class="['tab-btn', activeTab === 'stats' ? 'tab-active' : '']"
            @click="switchTab('stats')"
          >📊 Statistiques</button>
        </div>
        <div class="user-info">
          <div class="user-avatar">{{ userInitials }}</div>
          <div class="user-details">
            <span class="user-name">{{ authStore.user?.nom }}</span>
            <span :class="['badge', authStore.isAdmin ? 'badge-admin' : 'badge-user']">
              {{ authStore.isAdmin ? '👑 Admin' : '👤 Membre' }}
            </span>
          </div>
        </div>
        <!-- Toggle thème clair/sombre -->
        <button @click="toggleTheme" class="btn btn-ghost btn-sm" :title="isDark ? 'Mode clair' : 'Mode sombre'">
          {{ isDark ? '☀️' : '🌙' }}
        </button>
        <button @click="handleLogout" class="btn btn-ghost btn-sm">
          🚪 Déconnexion
        </button>
      </div>
    </nav>

    <!-- ── Toast global (succès / erreur) ─────────────────────────── -->
    <Transition name="toast">
      <div v-if="toast.show" :class="['global-toast', toast.type === 'error' ? 'toast-error' : 'toast-success']">
        {{ toast.message }}
      </div>
    </Transition>

    <!-- ── Corps principal ───────────────────────────────────────── -->
    <main class="dashboard-main">

      <!-- ══════════════════════════════════════════════════════════
           ONGLET PROJETS
      ══════════════════════════════════════════════════════════════ -->
      <div v-if="activeTab === 'projects'">

        <!-- En-tête avec titre + bouton créer -->
        <div class="dashboard-header fade-in">
          <div>
            <h1>Mes Projets</h1>
            <p>{{ filteredProjects.length }} projet{{ filteredProjects.length !== 1 ? 's' : '' }} en cours</p>
          </div>
          <div style="display: flex; gap: 10px; align-items: center;">
            <input v-model="searchQuery" type="text" class="form-input" placeholder="🔍 Rechercher..." style="width: 250px; padding: 8px 12px; border-radius: 20px;" />
            <!-- Bouton visible seulement pour les admins -->
            <button v-if="authStore.isAdmin" @click="showCreateModal = true" class="btn btn-primary">
              ＋ Nouveau Projet
            </button>
          </div>
        </div>

        <!-- État de chargement -->
        <div v-if="isLoading" class="loading-state">
          <div class="loading-spinner" style="width:40px;height:40px;border-width:3px;"></div>
          <p>Chargement des projets...</p>
        </div>

        <!-- État vide -->
        <div v-else-if="projects.length === 0" class="empty-state fade-in">
          <div class="empty-icon">📋</div>
          <h3>Aucun projet pour le moment</h3>
          <p v-if="authStore.isAdmin">
            Créez votre premier projet Kanban pour commencer.
          </p>
          <p v-else>
            Vous n'avez pas encore de projets assignés.
          </p>
          <button v-if="authStore.isAdmin" @click="showCreateModal = true" class="btn btn-primary">
            ＋ Créer un projet
          </button>
        </div>

        <!-- Grille des projets -->
        <div v-else class="projects-grid">
          <div
            v-for="project in filteredProjects"
            :key="project.id"
            class="project-card fade-in"
            @click="goToKanban(project.id)"
          >
            <!-- Couleur de bande unique par projet -->
            <div class="project-card-accent" :style="{ background: getProjectColor(project.id) }"></div>

            <div class="project-card-body">
              <div class="project-card-header">
                <h3 class="project-title">{{ project.titre }}</h3>
                <!-- Actions admin -->
                <div v-if="authStore.isAdmin" class="project-actions" @click.stop>
                  <button @click="openEditModal(project)" class="btn-icon" title="Modifier">✏️</button>
                  <button @click="confirmDelete(project)" class="btn-icon btn-icon-danger" title="Supprimer">🗑️</button>
                </div>
              </div>

              <p class="project-desc">
                {{ project.description || 'Aucune description.' }}
              </p>

              <div class="project-card-footer">
                <span class="project-date">
                  📅 {{ formatDate(project.date_creation) }}
                </span>
                <span class="project-link">Ouvrir le Kanban →</span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- ══════════════════════════════════════════════════════════
           ONGLET MES TÂCHES
      ══════════════════════════════════════════════════════════════ -->
      <div v-if="activeTab === 'my_tasks'">
        <div class="dashboard-header fade-in">
          <div>
            <h1>Mes Tâches</h1>
            <p>{{ myTasks.length }} tâche{{ myTasks.length !== 1 ? 's' : '' }} assignée{{ myTasks.length !== 1 ? 's' : '' }}</p>
          </div>
        </div>

        <div v-if="isLoadingTasks" class="loading-state">
          <div class="loading-spinner" style="width:40px;height:40px;border-width:3px;"></div>
          <p>Chargement de vos tâches...</p>
        </div>

        <div v-else-if="myTasks.length === 0" class="empty-state fade-in">
          <div class="empty-icon">🎯</div>
          <h3>Aucune tâche assignée</h3>
          <p>Vous n'avez aucune tâche assignée pour le moment.</p>
        </div>

        <div v-else class="projects-grid">
          <div
            v-for="task in filteredMyTasks"
            :key="task.id"
            class="project-card fade-in"
            @click="goToKanban(task.project_id)"
          >
            <!-- Bande de couleur basée sur le projet -->
            <div class="project-card-accent" :style="{ background: getProjectColor(task.project_id) }"></div>

            <div class="project-card-body">
              <div class="project-card-header">
                <h3 class="project-title">{{ task.titre }}</h3>
              </div>

              <p class="project-desc">
                {{ task.description || 'Aucune description.' }}
              </p>

              <div v-if="task.note_avancement" style="margin-top: 8px; padding: 8px; background: rgba(124, 92, 191, 0.08); border-left: 2px solid var(--color-accent); border-radius: 4px; font-size: 0.85rem;">
                <strong style="color: var(--color-accent-light); font-size: 0.75rem; text-transform: uppercase;">📝 Avancement:</strong>
                <p style="color: var(--color-text-secondary); margin-top: 2px;">{{ task.note_avancement }}</p>
              </div>

              <div style="margin-top: 10px; display: flex; gap: 8px; flex-wrap: wrap;">
                <span class="badge badge-user">📁 {{ task.project_titre }}</span>
                <span class="badge" style="background: var(--color-bg-input);">📌 {{ task.statut_titre }}</span>
                <span v-if="task.date_limite" class="badge" :style="{ background: isOverdue(task.date_limite) ? 'rgba(248, 113, 113, 0.15)' : 'rgba(16, 185, 129, 0.15)', color: isOverdue(task.date_limite) ? '#f87171' : '#10b981' }">
                  ⚠️ {{ formatDate(task.date_limite) }}
                </span>
              </div>

              <div class="project-card-footer" style="margin-top: 15px; display: flex; justify-content: space-between; align-items: center;">
                <button @click.stop="openAvancement(task)" class="btn btn-sm" style="background: rgba(124, 92, 191, 0.1); color: var(--color-accent-light); border: 1px solid rgba(124, 92, 191, 0.3);">
                  📝 Reporter l'avancement
                </button>
                <span class="project-link">Ouvrir le projet →</span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- ══════════════════════════════════════════════════════════
           ONGLET TOUTES LES TÂCHES (Admin) — DATA TABLE
      ══════════════════════════════════════════════════════════════ -->
      <div v-if="activeTab === 'all_tasks' && authStore.isAdmin">
        <div class="dashboard-header fade-in">
          <div>
            <h1>🌍 Toutes les Tâches (Supervision)</h1>
            <p>{{ filteredAllTasks.length }} / {{ allTasks.length }} tâche{{ allTasks.length !== 1 ? 's' : '' }}</p>
          </div>
        </div>

        <!-- Barre de filtres -->
        <div class="filters-bar fade-in">
          <input v-model="searchQuery" type="text" class="form-input filter-input" placeholder="🔍 Rechercher..." />
          <select v-model="filterProject" class="form-input filter-select">
            <option value="">Tous les projets</option>
            <option v-for="p in uniqueProjects" :key="p.id" :value="p.id">{{ p.titre }}</option>
          </select>
          <select v-model="filterMember" class="form-input filter-select">
            <option value="">Tous les membres</option>
            <option v-for="m in uniqueMembers" :key="m" :value="m">{{ m }}</option>
          </select>
          <select v-model="filterStatus" class="form-input filter-select">
            <option value="">Tous les statuts</option>
            <option v-for="s in uniqueStatuses" :key="s" :value="s">{{ s }}</option>
          </select>
          <button @click="filterOverdue = !filterOverdue"
            :class="['btn btn-sm', filterOverdue ? 'btn-danger' : 'btn-ghost']"
          >⚠️ {{ filterOverdue ? 'En retard (✕)' : 'En retard' }}</button>
          <button @click="resetFilters" class="btn btn-ghost btn-sm">🔄 Réinitialiser</button>
        </div>

        <div v-if="isLoadingTasks" class="loading-state">
          <div class="loading-spinner" style="width:40px;height:40px;border-width:3px;"></div>
          <p>Chargement...</p>
        </div>
        <div v-else-if="allTasks.length === 0" class="empty-state fade-in">
          <div class="empty-icon">🌍</div>
          <h3>Aucune tâche existante</h3>
        </div>
        <div v-else class="data-table-wrapper fade-in">
          <table class="data-table">
            <thead>
              <tr>
                <th @click="setSort('titre')" class="sortable">Tâche {{ sortIcon('titre') }}</th>
                <th @click="setSort('project_titre')" class="sortable">Projet {{ sortIcon('project_titre') }}</th>
                <th @click="setSort('assignee')" class="sortable">Assigné {{ sortIcon('assignee') }}</th>
                <th @click="setSort('statut_titre')" class="sortable">Statut {{ sortIcon('statut_titre') }}</th>
                <th @click="setSort('date_limite')" class="sortable">Date limite {{ sortIcon('date_limite') }}</th>
                <th>Avancement</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="task in filteredAllTasks" :key="task.id"
                class="data-row" @click="goToKanban(task.project_id)"
                :title="'Ouvrir: ' + task.project_titre">
                <td>
                  <div class="cell-task">
                    <div v-if="task.label" class="cell-label-dot" :style="{background: task.label}"></div>
                    <span class="cell-title">{{ task.titre }}</span>
                  </div>
                </td>
                <td><span class="badge badge-user" style="font-size:0.72rem">📁 {{ task.project_titre }}</span></td>
                <td>
                  <div v-if="task.assignee" class="cell-assignee">
                    <div class="mini-avatar">{{ getMemberInitials(task.assignee.nom) }}</div>
                    <span>{{ task.assignee.nom }}</span>
                  </div>
                  <span v-else class="text-muted">Non assignée</span>
                </td>
                <td><span class="badge" style="background:var(--color-bg-input)">{{ task.statut_titre }}</span></td>
                <td>
                  <span v-if="task.date_limite"
                    :class="['deadline-cell', isOverdue(task.date_limite) ? 'overdue' : 'on-time']">⚠️ {{ formatDate(task.date_limite) }}</span>
                  <span v-else class="text-muted">—</span>
                </td>
                <td>
                  <div v-if="task.note_avancement" class="cell-note" :title="task.note_avancement">
                    {{ task.note_avancement.slice(0,40) }}{{ task.note_avancement.length > 40 ? '...' : '' }}
                  </div>
                  <span v-else class="text-muted">—</span>
                </td>
              </tr>
            </tbody>
          </table>
          <div v-if="filteredAllTasks.length === 0" class="no-results">
            <p>🔍 Aucun résultat ne correspond aux filtres.</p>
          </div>
        </div>
      </div>

      <!-- ══════════════════════════════════════════════════════════
           ONGLET STATISTIQUES (Admin)
      ══════════════════════════════════════════════════════════════ -->
      <div v-if="activeTab === 'stats' && authStore.isAdmin">
        <div class="dashboard-header fade-in">
          <div>
            <h1>📊 Statistiques de la plateforme</h1>
            <p>Vue d'ensemble de toute l'activité</p>
          </div>
        </div>
        <div v-if="isLoadingStats" class="loading-state">
          <div class="loading-spinner" style="width:40px;height:40px;border-width:3px;"></div>
          <p>Chargement des statistiques...</p>
        </div>
        <div v-else class="stats-layout fade-in">
          <div class="kpi-grid">
            <div class="kpi-card">
              <div class="kpi-icon">📌</div>
              <div class="kpi-value">{{ stats.total_tasks }}</div>
              <div class="kpi-label">Tâches totales</div>
            </div>
            <div class="kpi-card kpi-danger">
              <div class="kpi-icon">⚠️</div>
              <div class="kpi-value">{{ stats.overdue_count }}</div>
              <div class="kpi-label">En retard</div>
            </div>
            <div class="kpi-card kpi-muted">
              <div class="kpi-icon">👤</div>
              <div class="kpi-value">{{ stats.unassigned_count }}</div>
              <div class="kpi-label">Non assignées</div>
            </div>
          </div>
          <div class="charts-grid">
            <div class="chart-card">
              <h3>🥧 Répartition par statut</h3>
              <div class="chart-container"><canvas ref="pieChartRef"></canvas></div>
            </div>
            <div class="chart-card">
              <h3>📊 Charge par membre</h3>
              <div class="chart-container"><canvas ref="barChartRef"></canvas></div>
            </div>
          </div>
        </div>
      </div>



      <!-- ══════════════════════════════════════════════════════════
           ONGLET MEMBRES (admin uniquement)
      ══════════════════════════════════════════════════════════════ -->
      <div v-if="activeTab === 'members' && authStore.isAdmin">

        <!-- En-tête membres -->
        <div class="dashboard-header fade-in">
          <div>
            <h1>👥 Membres de l'équipe</h1>
            <p>{{ members.length }} membre{{ members.length !== 1 ? 's' : '' }} inscrits</p>
          </div>
          <button @click="openCreateMemberModal" class="btn btn-primary">
            ＋ Ajouter un membre
          </button>
        </div>

        <!-- Chargement membres -->
        <div v-if="isLoadingMembers" class="loading-state">
          <div class="loading-spinner" style="width:40px;height:40px;border-width:3px;"></div>
          <p>Chargement des membres...</p>
        </div>

        <!-- Aucun membre -->
        <div v-else-if="members.length === 0" class="empty-state fade-in">
          <div class="empty-icon">👤</div>
          <h3>Aucun membre inscrit</h3>
          <p>Invitez vos collègues à créer un compte sur KanbanApp.</p>
        </div>

        <!-- Liste des membres -->
        <div v-else class="members-grid fade-in">
          <div
            v-for="member in members"
            :key="member.id"
            class="member-card"
          >
            <!-- Avatar avec initiales -->
            <div class="member-avatar" :style="{ background: getMemberColor(member.id) }">
              {{ getMemberInitials(member.nom) }}
            </div>
            <div class="member-info">
              <span class="member-name">{{ member.nom }}</span>
              <span class="member-email">{{ member.email }}</span>
              <div class="member-badges">
                <span
                  v-for="role in member.roles"
                  :key="role"
                  :class="['badge', role === 'ROLE_ADMIN' ? 'badge-admin' : 'badge-user']"
                >
                  {{ role === 'ROLE_ADMIN' ? '👑 Admin' : '👤 Membre' }}
                </span>
              </div>
            </div>
            <div style="display:flex; flex-direction:column; align-items:flex-end; gap:6px;">
              <div class="member-id">#{{ member.id }}</div>
              <div v-if="!member.roles.includes('ROLE_ADMIN')" style="display:flex; gap:4px;">
                <button
                  @click="openEditMemberModal(member)"
                  class="btn-icon"
                  title="Modifier ce membre"
                >✏️</button>
                <button
                  @click="confirmDeleteMember(member)"
                  class="btn-icon btn-icon-danger"
                  title="Supprimer ce membre"
                >🗑️</button>
              </div>
            </div>
          </div>
        </div>
      </div>

    </main>

    <!-- ── Modal : Créer un projet ─────────────────────────────── -->
    <div v-if="showCreateModal" class="modal-overlay" @click.self="showCreateModal = false">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title">✨ Nouveau Projet</h2>
          <button class="modal-close" @click="showCreateModal = false">×</button>
        </div>
        <form @submit.prevent="createProject" class="modal-form">
          <div class="form-group">
            <label class="form-label">Titre du projet *</label>
            <input v-model="newProject.titre" type="text" class="form-input"
              placeholder="Ex : Refonte du site web" required />
          </div>
          <div class="form-group">
            <label class="form-label">Description</label>
            <textarea v-model="newProject.description" class="form-input" rows="3"
              placeholder="Décrivez votre projet..."></textarea>
          </div>
          <p class="modal-hint">💡 3 colonnes par défaut seront créées : À faire, En cours, Terminé</p>
          <div class="modal-actions">
            <button type="button" class="btn btn-secondary" @click="showCreateModal = false">Annuler</button>
            <button type="submit" class="btn btn-primary" :disabled="isSubmitting">
              <span v-if="isSubmitting" class="loading-spinner"></span>
              <span v-else>Créer le projet</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- ── Modal : Modifier un projet ──────────────────────────── -->
    <div v-if="showEditModal" class="modal-overlay" @click.self="showEditModal = false">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title">✏️ Modifier le projet</h2>
          <button class="modal-close" @click="showEditModal = false">×</button>
        </div>
        <form @submit.prevent="updateProject" class="modal-form">
          <div class="form-group">
            <label class="form-label">Titre</label>
            <input v-model="editProject.titre" type="text" class="form-input" required />
          </div>
          <div class="form-group">
            <label class="form-label">Description</label>
            <textarea v-model="editProject.description" class="form-input" rows="3"></textarea>
          </div>
          <div class="modal-actions">
            <button type="button" class="btn btn-secondary" @click="showEditModal = false">Annuler</button>
            <button type="submit" class="btn btn-primary" :disabled="isSubmitting">
              <span v-if="isSubmitting" class="loading-spinner"></span>
              <span v-else>Sauvegarder</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- ── Modal : État d'avancement ───────────────────────────── -->
    <div v-if="showAvancementModal" class="modal-overlay" @click.self="showAvancementModal = false">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title">📝 État d'avancement</h2>
          <button class="modal-close" @click="showAvancementModal = false">×</button>
        </div>
        <form @submit.prevent="updateAvancement" class="modal-form">
          <div class="form-group">
            <label class="form-label">Note d'avancement</label>
            <textarea v-model="editAvancement.texte" class="form-input" rows="4"
              placeholder="Décrivez ce qui a été fait ou ce qui bloque..."></textarea>
          </div>
          <div class="modal-actions">
            <button type="button" class="btn btn-secondary" @click="showAvancementModal = false">Annuler</button>
            <button type="submit" class="btn btn-primary" :disabled="isSubmitting">
              <span v-if="isSubmitting" class="loading-spinner"></span>
              <span v-else>Mettre à jour</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- ── Modal : Créer un membre ───────────────────────────────── -->
    <div v-if="showCreateMemberModal" class="modal-overlay" @click.self="showCreateMemberModal = false">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title">＋ Ajouter un membre</h2>
          <button class="modal-close" @click="showCreateMemberModal = false">×</button>
        </div>
        <form @submit.prevent="createMember" class="modal-form">
          <div class="form-group">
            <label class="form-label">Nom complet *</label>
            <input v-model="newMember.nom" type="text" class="form-input" placeholder="Ex : Alice Dupont" required />
          </div>
          <div class="form-group">
            <label class="form-label">Email *</label>
            <input v-model="newMember.email" type="email" class="form-input" placeholder="alice@example.com" required />
          </div>
          <div class="form-group">
            <label class="form-label">Mot de passe *</label>
            <input v-model="newMember.mot_de_passe" type="password" class="form-input" placeholder="Minimum 6 caractères" required minlength="6" />
          </div>
          <div class="modal-actions">
            <button type="button" class="btn btn-secondary" @click="showCreateMemberModal = false">Annuler</button>
            <button type="submit" class="btn btn-primary" :disabled="isSubmitting">
              <span v-if="isSubmitting" class="loading-spinner"></span>
              <span v-else>Créer le membre</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- ── Modal : Modifier un membre ─────────────────────────────── -->
    <div v-if="showEditMemberModal" class="modal-overlay" @click.self="showEditMemberModal = false">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title">✏️ Modifier le membre</h2>
          <button class="modal-close" @click="showEditMemberModal = false">×</button>
        </div>
        <form @submit.prevent="updateMember" class="modal-form">
          <div class="form-group">
            <label class="form-label">Nom complet *</label>
            <input v-model="editMember.nom" type="text" class="form-input" required />
          </div>
          <div class="form-group">
            <label class="form-label">Email *</label>
            <input v-model="editMember.email" type="email" class="form-input" required />
          </div>
          <div class="form-group">
            <label class="form-label">Nouveau mot de passe</label>
            <input v-model="editMember.mot_de_passe" type="password" class="form-input" placeholder="Laisser vide pour ne pas changer" />
          </div>
          <div class="modal-actions">
            <button type="button" class="btn btn-secondary" @click="showEditMemberModal = false">Annuler</button>
            <button type="submit" class="btn btn-primary" :disabled="isSubmitting">
              <span v-if="isSubmitting" class="loading-spinner"></span>
              <span v-else>Sauvegarder</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- ── Modal : Confirmation suppression membre ───────────────── -->
    <div v-if="showDeleteMemberConfirm" class="modal-overlay" @click.self="showDeleteMemberConfirm = false">
      <div class="modal-content" style="max-width:380px">
        <div class="modal-header">
          <h2 class="modal-title">🗑️ Supprimer ce membre ?</h2>
          <button class="modal-close" @click="showDeleteMemberConfirm = false">×</button>
        </div>
        <p style="margin-bottom:var(--spacing-lg)">
          Le compte de <strong>"{{ memberToDelete?.nom }}"</strong> sera définitivement supprimé.
          Ses tâches assignées seront désassignées.
        </p>
        <div class="modal-actions">
          <button class="btn btn-secondary" @click="showDeleteMemberConfirm = false">Annuler</button>
          <button class="btn btn-danger" @click="deleteMember" :disabled="isSubmitting">
            <span v-if="isSubmitting" class="loading-spinner"></span>
            <span v-else>Oui, supprimer</span>
          </button>
        </div>
      </div>
    </div>

    <!-- ── Modal : Confirmation suppression ─────────────────────── -->
    <div v-if="showDeleteConfirm" class="modal-overlay" @click.self="showDeleteConfirm = false">
      <div class="modal-content" style="max-width:380px">
        <div class="modal-header">
          <h2 class="modal-title">🗑️ Supprimer le projet ?</h2>
          <button class="modal-close" @click="showDeleteConfirm = false">×</button>
        </div>
        <p style="margin-bottom:var(--spacing-lg)">
          Cette action est irréversible. Toutes les colonnes et tâches du projet
          <strong>"{{ projectToDelete?.titre }}"</strong> seront supprimées.
        </p>
        <div class="modal-actions">
          <button class="btn btn-secondary" @click="showDeleteConfirm = false">Annuler</button>
          <button class="btn btn-danger" @click="deleteProject" :disabled="isSubmitting">
            <span v-if="isSubmitting" class="loading-spinner"></span>
            <span v-else>Oui, supprimer</span>
          </button>
        </div>
      </div>
    </div>

  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, watch, nextTick } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import api from '../services/api'
import { Chart, registerables } from 'chart.js'
Chart.register(...registerables)

const router    = useRouter()
const authStore = useAuthStore()

// ── État ────────────────────────────────────────────────────────────
const projects          = ref([])
const members           = ref([])
const myTasks           = ref([])
const allTasks          = ref([])
const isLoading         = ref(true)
const isLoadingMembers  = ref(false)
const isLoadingTasks    = ref(false)
const isSubmitting      = ref(false)
const showCreateModal        = ref(false)
const showEditModal          = ref(false)
const showAvancementModal    = ref(false)
const showDeleteConfirm      = ref(false)
const showDeleteMemberConfirm = ref(false)
const showCreateMemberModal   = ref(false)
const showEditMemberModal     = ref(false)
const projectToDelete        = ref(null)
const memberToDelete         = ref(null)
const memberToEdit           = ref(null)
const activeTab         = ref('projects') // Projets visible pour tous
const searchQuery       = ref('')

// ── Toast global ────────────────────────────────────────────────────
const toast = reactive({ show: false, message: '', type: 'success' })
let toastTimer = null
function showToastMsg(message, type = 'success') {
  if (toastTimer) clearTimeout(toastTimer)
  toast.message = message
  toast.type    = type
  toast.show    = true
  toastTimer = setTimeout(() => { toast.show = false }, 3000)
}

// ── Thème ───────────────────────────────────────────────────────────
const isDark = ref(document.documentElement.getAttribute('data-theme') !== 'light')
function toggleTheme() {
  isDark.value = !isDark.value
  document.documentElement.setAttribute('data-theme', isDark.value ? 'dark' : 'light')
  localStorage.setItem('kanban-theme', isDark.value ? 'dark' : 'light')
}
// Charger le thème sauvegardé
const savedTheme = localStorage.getItem('kanban-theme')
if (savedTheme) {
  isDark.value = savedTheme === 'dark'
  document.documentElement.setAttribute('data-theme', savedTheme)
}

const newProject  = reactive({ titre: '', description: '' })
const editProject = reactive({ id: null, titre: '', description: '' })
const editAvancement = reactive({ id: null, texte: '' })
const newMember  = reactive({ nom: '', email: '', mot_de_passe: '' })
const editMember = reactive({ id: null, nom: '', email: '', mot_de_passe: '' })

// ── État Filtres (Data Table all_tasks) ─────────────────────────────────────
const filterProject = ref('')
const filterMember  = ref('')
const filterStatus  = ref('')
const filterOverdue = ref(false)
const sortKey       = ref('')
const sortAsc       = ref(true)

// ── État Statistiques ───────────────────────────────────────────────────
const isLoadingStats = ref(false)
const stats          = ref({ total_tasks: 0, overdue_count: 0, unassigned_count: 0, tasks_by_status: [], tasks_by_member: [] })
const pieChartRef    = ref(null)
const barChartRef    = ref(null)
let pieChartInstance = null
let barChartInstance = null

// ── Calculées ────────────────────────────────────────────────────────

/** Initiales de l'utilisateur pour l'avatar */
const userInitials = computed(() => {
  const name = authStore.user?.nom || 'U'
  return name.split(' ').map(w => w[0]).join('').toUpperCase().slice(0, 2)
})

const filteredProjects = computed(() => {
  if (!searchQuery.value) return projects.value
  const q = searchQuery.value.toLowerCase()
  return projects.value.filter(p => p.titre.toLowerCase().includes(q) || (p.description && p.description.toLowerCase().includes(q)))
})

const filteredMyTasks = computed(() => {
  if (!searchQuery.value) return myTasks.value
  const q = searchQuery.value.toLowerCase()
  return myTasks.value.filter(t => t.titre.toLowerCase().includes(q) || (t.description && t.description.toLowerCase().includes(q)))
})

const filteredAllTasks = computed(() => {
  let list = allTasks.value
  const q = searchQuery.value.toLowerCase()
  if (q) list = list.filter(t => t.titre.toLowerCase().includes(q) || (t.description && t.description.toLowerCase().includes(q)))
  if (filterProject.value) list = list.filter(t => t.project_id === filterProject.value)
  if (filterMember.value)  list = list.filter(t => t.assignee?.nom === filterMember.value)
  if (filterStatus.value)  list = list.filter(t => t.statut_titre === filterStatus.value)
  if (filterOverdue.value) list = list.filter(t => isOverdue(t.date_limite))
  if (sortKey.value) {
    list = [...list].sort((a, b) => {
      let va = a[sortKey.value] ?? ''
      let vb = b[sortKey.value] ?? ''
      if (sortKey.value === 'assignee') { va = a.assignee?.nom ?? ''; vb = b.assignee?.nom ?? '' }
      if (sortKey.value === 'date_limite') { va = va ? new Date(va) : new Date(0); vb = vb ? new Date(vb) : new Date(0) }
      if (typeof va === 'string') va = va.toLowerCase()
      if (typeof vb === 'string') vb = vb.toLowerCase()
      if (va < vb) return sortAsc.value ? -1 : 1
      if (va > vb) return sortAsc.value ? 1 : -1
      return 0
    })
  }
  return list
})

const uniqueProjects = computed(() => {
  const seen = new Map()
  allTasks.value.forEach(t => { if (!seen.has(t.project_id)) seen.set(t.project_id, { id: t.project_id, titre: t.project_titre }) })
  return [...seen.values()]
})

const uniqueMembers = computed(() => {
  const s = new Set()
  allTasks.value.forEach(t => { if (t.assignee) s.add(t.assignee.nom) })
  return [...s]
})

const uniqueStatuses = computed(() => {
  const s = new Set()
  allTasks.value.forEach(t => s.add(t.statut_titre))
  return [...s]
})

// ── Cycle de vie ─────────────────────────────────────────────────────
onMounted(() => {
  fetchProjects() // Toujours charger les projets (admin et membres)
})

/**
 * Gère le changement d'onglet : réinitialise la recherche et charge les données.
 * CORRECTION BUG : la recherche était partagée entre les onglets.
 */
function switchTab(tab) {
  activeTab.value   = tab
  searchQuery.value = '' // Réinitialiser la recherche à chaque changement d'onglet
  resetFilters()
  if (tab === 'all_tasks')  fetchAllTasks(true)  // force reload
  if (tab === 'my_tasks')   fetchMyTasks(true)   // force reload
  if (tab === 'members')    fetchMembers(true)   // force reload
  if (tab === 'stats')      fetchStats(true)     // force reload
  if (tab === 'projects')   fetchProjects()      // toujours à jour
}

// ── Méthodes ─────────────────────────────────────────────────────────

/** Charge la liste des projets depuis l'API */
async function fetchProjects() {
  isLoading.value = true
  try {
    const response = await api.get('/projects')
    projects.value = response.data
  } catch (error) {
    console.error('Erreur lors du chargement des projets:', error)
  } finally {
    isLoading.value = false
  }
}

/**
 * Charge la liste des membres (admin seulement).
 * @param {boolean} force - Si true, force le rechargement même si déjà chargé.
 * CORRECTION BUG : le guard `length > 0` empêchait le rechargement après mutations.
 */
async function fetchMembers(force = false) {
  if (!force && members.value.length > 0) return
  isLoadingMembers.value = true
  try {
    const response = await api.get('/utilisateurs')
    members.value = response.data
  } catch (error) {
    console.error('Erreur lors du chargement des membres:', error)
  } finally {
    isLoadingMembers.value = false
  }
}

/**
 * Charge les tâches assignées à l'utilisateur connecté.
 * @param {boolean} force - Si true, force le rechargement.
 */
async function fetchMyTasks(force = false) {
  if (!force && myTasks.value.length > 0) return
  isLoadingTasks.value = true
  try {
    const response = await api.get('/taches/mes-taches')
    myTasks.value = response.data
  } catch (error) {
    console.error('Erreur lors du chargement de vos tâches:', error)
  } finally {
    isLoadingTasks.value = false
  }
}

/**
 * Charge TOUTES les tâches (Admin uniquement).
 * @param {boolean} force - Si true, force le rechargement.
 */
async function fetchAllTasks(force = false) {
  if (!force && allTasks.value.length > 0) return
  isLoadingTasks.value = true
  try {
    const response = await api.get('/taches/all')
    allTasks.value = response.data
  } catch (error) {
    console.error('Erreur lors du chargement de toutes les tâches:', error)
  } finally {
    isLoadingTasks.value = false
  }
}

/** Navigue vers la vue Kanban du projet */
function goToKanban(projectId) {
  router.push(`/kanban/${projectId}`)
}

/** Crée un nouveau projet via POST /api/projects */
async function createProject() {
  isSubmitting.value = true
  try {
    await api.post('/projects', {
      titre:       newProject.titre,
      description: newProject.description
    })
    showCreateModal.value = false
    newProject.titre = newProject.description = ''
    await fetchProjects()
    showToastMsg('✅ Projet créé avec succès !')
  } catch (error) {
    showToastMsg('❌ Erreur : ' + (error.response?.data?.error || error.message), 'error')
  } finally {
    isSubmitting.value = false
  }
}

/** Ouvre le modal d'édition avec les données du projet */
function openEditModal(project) {
  editProject.id          = project.id
  editProject.titre       = project.titre
  editProject.description = project.description || ''
  showEditModal.value     = true
}

/** Met à jour un projet via PUT /api/projects/{id} */
async function updateProject() {
  isSubmitting.value = true
  try {
    await api.put(`/projects/${editProject.id}`, {
      titre:       editProject.titre,
      description: editProject.description
    })
    showEditModal.value = false
    await fetchProjects()
    showToastMsg('✅ Projet mis à jour !')
  } catch (error) {
    showToastMsg('❌ Erreur : ' + (error.response?.data?.error || error.message), 'error')
  } finally {
    isSubmitting.value = false
  }
}

/** Affiche la confirmation de suppression */
function confirmDelete(project) {
  projectToDelete.value   = project
  showDeleteConfirm.value = true
}

/** Ouvre le modal d'avancement pour une tâche */
function openAvancement(task) {
  editAvancement.id = task.id
  editAvancement.texte = task.note_avancement || ''
  showAvancementModal.value = true
}

/** Met à jour UNIQUEMENT la note d'avancement via PUT /api/taches/{id} */
async function updateAvancement() {
  isSubmitting.value = true
  try {
    await api.put(`/taches/${editAvancement.id}`, {
      note_avancement: editAvancement.texte
    })
    // Mettre à jour localement sans recharger
    const task = myTasks.value.find(t => t.id === editAvancement.id)
    if (task) task.note_avancement = editAvancement.texte
    showAvancementModal.value = false
    showToastMsg('✅ Avancement mis à jour !')
  } catch (error) {
    showToastMsg('❌ Erreur : ' + (error.response?.data?.error || error.message), 'error')
  } finally {
    isSubmitting.value = false
  }
}

/** Supprime un projet via DELETE /api/projects/{id} */
async function deleteProject() {
  isSubmitting.value = true
  const nom = projectToDelete.value?.titre
  try {
    await api.delete(`/projects/${projectToDelete.value.id}`)
    showDeleteConfirm.value = false
    projectToDelete.value   = null
    await fetchProjects()
    showToastMsg(`🗑️ Projet "${nom}" supprimé.`)
  } catch (error) {
    showToastMsg('❌ Erreur : ' + (error.response?.data?.error || error.message), 'error')
  } finally {
    isSubmitting.value = false
  }
}

/** Affiche la confirmation de suppression d'un membre */
function confirmDeleteMember(member) {
  memberToDelete.value          = member
  showDeleteMemberConfirm.value = true
}

/** Supprime un membre via DELETE /api/utilisateurs/{id} */
async function deleteMember() {
  isSubmitting.value = true
  const nom = memberToDelete.value?.nom
  try {
    await api.delete(`/utilisateurs/${memberToDelete.value.id}`)
    members.value = members.value.filter(m => m.id !== memberToDelete.value.id)
    showDeleteMemberConfirm.value = false
    memberToDelete.value          = null
    showToastMsg(`🗑️ Membre "${nom}" supprimé.`)
  } catch (error) {
    showToastMsg('❌ ' + (error.response?.data?.error || 'Erreur lors de la suppression'), 'error')
  } finally {
    isSubmitting.value = false
  }
}

/** Ouvre le modal de création de membre */
function openCreateMemberModal() {
  newMember.nom = ''
  newMember.email = ''
  newMember.mot_de_passe = ''
  showCreateMemberModal.value = true
}

/** Crée un membre via POST /api/utilisateurs */
async function createMember() {
  isSubmitting.value = true
  try {
    const res = await api.post('/utilisateurs', {
      nom:          newMember.nom,
      email:        newMember.email,
      mot_de_passe: newMember.mot_de_passe,
    })
    members.value.push(res.data)
    showCreateMemberModal.value = false
    showToastMsg(`✅ Membre "${newMember.nom}" créé avec succès !`)
  } catch (error) {
    showToastMsg('❌ ' + (error.response?.data?.error || 'Erreur lors de la création'), 'error')
  } finally {
    isSubmitting.value = false
  }
}

/** Ouvre le modal d'édition avec les données du membre */
function openEditMemberModal(member) {
  memberToEdit.value     = member
  editMember.id          = member.id
  editMember.nom         = member.nom
  editMember.email       = member.email
  editMember.mot_de_passe = ''
  showEditMemberModal.value = true
}

/** Met à jour un membre via PUT /api/utilisateurs/{id} */
async function updateMember() {
  isSubmitting.value = true
  try {
    const payload = { nom: editMember.nom, email: editMember.email }
    if (editMember.mot_de_passe) payload.mot_de_passe = editMember.mot_de_passe
    const res = await api.put(`/utilisateurs/${editMember.id}`, payload)
    const idx = members.value.findIndex(m => m.id === editMember.id)
    if (idx !== -1) members.value[idx] = res.data
    showEditMemberModal.value = false
    showToastMsg(`✅ Membre "${editMember.nom}" mis à jour !`)
  } catch (error) {
    showToastMsg('❌ ' + (error.response?.data?.error || 'Erreur lors de la mise à jour'), 'error')
  } finally {
    isSubmitting.value = false
  }
}

/** Déconnexion */
function handleLogout() {
  authStore.logout()
  router.push('/login')
}

/** Formater la date en français */
function formatDate(dateStr) {
  if (!dateStr) return 'Date inconnue'
  const date = new Date(dateStr)
  if (isNaN(date)) return 'Date invalide'
  return date.toLocaleDateString('fr-FR', {
    day: 'numeric', month: 'short', year: 'numeric'
  })
}

/** Vérifier si la date est dépassée */
function isOverdue(dateStr) {
  if (!dateStr) return false;
  const today = new Date();
  today.setHours(0,0,0,0);
  const limit = new Date(dateStr);
  return limit < today;
}

/**
 * Génère une couleur unique et cohérente par ID de projet.
 */
function getProjectColor(projectId) {
  const gradients = [
    'linear-gradient(135deg, #7c5cbf, #a78bfa)',
    'linear-gradient(135deg, #3b82f6, #60a5fa)',
    'linear-gradient(135deg, #10b981, #34d399)',
    'linear-gradient(135deg, #f59e0b, #fbbf24)',
    'linear-gradient(135deg, #ef4444, #f87171)',
    'linear-gradient(135deg, #8b5cf6, #c084fc)',
    'linear-gradient(135deg, #06b6d4, #22d3ee)',
  ]
  return gradients[projectId % gradients.length]
}

/** Génère une couleur d'avatar unique par ID de membre */
function getMemberColor(memberId) {
  const colors = [
    'linear-gradient(135deg, #7c5cbf, #a78bfa)',
    'linear-gradient(135deg, #3b82f6, #60a5fa)',
    'linear-gradient(135deg, #10b981, #34d399)',
    'linear-gradient(135deg, #f59e0b, #fbbf24)',
    'linear-gradient(135deg, #ef4444, #f87171)',
    'linear-gradient(135deg, #ec4899, #f472b6)',
    'linear-gradient(135deg, #06b6d4, #22d3ee)',
  ]
  return colors[memberId % colors.length]
}

/** Calcule les initiales d'un membre */
function getMemberInitials(nom) {
  return nom.split(' ').map(w => w[0]).join('').toUpperCase().slice(0, 2)
}

// ── Filtres & Tri (Data Table) ────────────────────────────────────────────

function setSort(key) {
  if (sortKey.value === key) {
    sortAsc.value = !sortAsc.value
  } else {
    sortKey.value = key
    sortAsc.value = true
  }
}

function sortIcon(key) {
  if (sortKey.value !== key) return '▵▿'
  return sortAsc.value ? '▲' : '▼'
}

function resetFilters() {
  searchQuery.value  = ''
  filterProject.value = ''
  filterMember.value  = ''
  filterStatus.value  = ''
  filterOverdue.value = false
  sortKey.value       = ''
  sortAsc.value       = true
}

// ── Statistiques ──────────────────────────────────────────────────────────

/**
 * Charge les statistiques.
 * @param {boolean} force - Si true, force le rechargement même si déjà chargé.
 */
async function fetchStats(force = false) {
  if (!force && stats.value.total_tasks > 0) return
  isLoadingStats.value = true
  try {
    const res = await api.get('/statistics')
    stats.value = res.data
    await nextTick()
    renderCharts()
  } catch (e) {
    console.error('Erreur stats:', e)
  } finally {
    isLoadingStats.value = false
  }
}

function renderCharts() {
  const isDark = document.documentElement.getAttribute('data-theme') !== 'light'
  const textColor = isDark ? '#9d9bb5' : '#4b5563'
  const gridColor = isDark ? 'rgba(255,255,255,0.07)' : '#e5e7eb'

  const statusLabels = stats.value.tasks_by_status.map(s => s.statut)
  const statusData   = stats.value.tasks_by_status.map(s => parseInt(s.count))
  const memberLabels = stats.value.tasks_by_member.map(m => m.nom)
  const memberData   = stats.value.tasks_by_member.map(m => parseInt(m.count))

  const palette = ['#7c5cbf','#3b82f6','#10b981','#f59e0b','#ef4444','#8b5cf6','#06b6d4']

  if (pieChartInstance) pieChartInstance.destroy()
  if (pieChartRef.value) {
    pieChartInstance = new Chart(pieChartRef.value, {
      type: 'doughnut',
      data: {
        labels: statusLabels,
        datasets: [{ data: statusData, backgroundColor: palette, borderWidth: 2, borderColor: isDark ? '#1a1825' : '#fff' }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: true,
        plugins: {
          legend: { position: 'bottom', labels: { color: textColor, padding: 16, font: { size: 12 } } }
        }
      }
    })
  }

  if (barChartInstance) barChartInstance.destroy()
  if (barChartRef.value) {
    barChartInstance = new Chart(barChartRef.value, {
      type: 'bar',
      data: {
        labels: memberLabels,
        datasets: [{
          label: 'Tâches assignées',
          data: memberData,
          backgroundColor: palette.map(c => c + 'cc'),
          borderColor: palette,
          borderWidth: 2,
          borderRadius: 6
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: true,
        plugins: { legend: { display: false } },
        scales: {
          x: { ticks: { color: textColor }, grid: { color: gridColor } },
          y: { ticks: { color: textColor, stepSize: 1 }, grid: { color: gridColor }, beginAtZero: true }
        }
      }
    })
  }
}
</script>

<style scoped>
/* ── Layout dashboard ─────────────────────────────────────────────── */
.dashboard-page {
  min-height: 100vh;
  background: var(--color-bg-primary);
}

/* Navbar */
.navbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: var(--spacing-md) var(--spacing-xl);
  background: var(--color-bg-secondary);
  border-bottom: 1px solid var(--color-border);
  position: sticky;
  top: 0;
  z-index: 100;
  backdrop-filter: blur(10px);
}

.navbar-brand {
  display: flex;
  align-items: center;
  gap: 10px;
}

.logo-icon { font-size: 1.4rem; }

.logo-text {
  font-size: 1.2rem;
  font-weight: 800;
  background: linear-gradient(135deg, var(--color-accent-light), #a78bfa);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

.navbar-right {
  display: flex;
  align-items: center;
  gap: var(--spacing-md);
}

/* Onglets */
.tab-switcher {
  display: flex;
  background: var(--color-bg-input);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  padding: 3px;
  gap: 3px;
}

.tab-btn {
  background: none;
  border: none;
  padding: 6px 14px;
  border-radius: var(--radius-sm);
  font-size: 0.85rem;
  font-weight: 600;
  color: var(--color-text-muted);
  cursor: pointer;
  transition: all var(--transition-fast);
}

.tab-btn:hover {
  color: var(--color-text-primary);
}

.tab-active {
  background: var(--color-accent) !important;
  color: white !important;
}

.user-info {
  display: flex;
  align-items: center;
  gap: var(--spacing-sm);
}

.user-avatar {
  width: 36px;
  height: 36px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--color-accent), var(--color-accent-light));
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.8rem;
  font-weight: 700;
  color: white;
}

.user-details {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.user-name {
  font-size: 0.875rem;
  font-weight: 600;
  line-height: 1;
}

/* Corps principal */
.dashboard-main {
  max-width: 1300px;
  margin: 0 auto;
  padding: var(--spacing-xl) var(--spacing-lg);
}

.dashboard-header {
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  margin-bottom: var(--spacing-xl);
}

.dashboard-header h1 {
  margin-bottom: 4px;
}

/* Grille des projets */
.projects-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
  gap: var(--spacing-lg);
}

/* Carte de projet */
.project-card {
  background: var(--color-bg-card);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-lg);
  overflow: hidden;
  cursor: pointer;
  transition: all var(--transition-normal);
  position: relative;
}

.project-card:hover {
  transform: translateY(-4px);
  box-shadow: var(--shadow-lg);
  border-color: rgba(124, 92, 191, 0.4);
}

.project-card-accent {
  height: 5px;
  width: 100%;
}

.project-card-body {
  padding: var(--spacing-lg);
}

.project-card-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  margin-bottom: var(--spacing-sm);
}

.project-title {
  font-size: 1.1rem;
  font-weight: 700;
  margin: 0;
  flex: 1;
}

.project-actions {
  display: flex;
  gap: 4px;
  opacity: 0;
  transition: opacity var(--transition-fast);
}

.project-card:hover .project-actions {
  opacity: 1;
}

.btn-icon {
  background: none;
  border: none;
  cursor: pointer;
  padding: 4px 6px;
  border-radius: var(--radius-sm);
  font-size: 0.9rem;
  transition: background var(--transition-fast);
}

.btn-icon:hover { background: var(--color-bg-input); }
.btn-icon-danger:hover { background: rgba(248, 113, 113, 0.15); }

.project-desc {
  font-size: 0.875rem;
  color: var(--color-text-muted);
  margin-bottom: var(--spacing-md);
  overflow: hidden;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  line-height: 1.5;
}

.project-card-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.project-date {
  font-size: 0.75rem;
  color: var(--color-text-muted);
}

.project-link {
  font-size: 0.8rem;
  color: var(--color-accent-light);
  font-weight: 600;
  letter-spacing: 0.3px;
}

/* ── Section Membres ──────────────────────────────────────────────── */
.members-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
  gap: var(--spacing-md);
}

.member-card {
  display: flex;
  align-items: center;
  gap: var(--spacing-md);
  background: var(--color-bg-card);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-lg);
  padding: var(--spacing-md) var(--spacing-lg);
  transition: all var(--transition-normal);
  position: relative;
}

.member-card:hover {
  transform: translateY(-2px);
  box-shadow: var(--shadow-md);
  border-color: rgba(124, 92, 191, 0.3);
}

.member-avatar {
  width: 48px;
  height: 48px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1rem;
  font-weight: 800;
  color: white;
  flex-shrink: 0;
}

.member-info {
  display: flex;
  flex-direction: column;
  gap: 4px;
  flex: 1;
  min-width: 0;
}

.member-name {
  font-size: 0.95rem;
  font-weight: 700;
  color: var(--color-text-primary);
}

.member-email {
  font-size: 0.8rem;
  color: var(--color-text-muted);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.member-badges {
  display: flex;
  gap: 4px;
  flex-wrap: wrap;
  margin-top: 2px;
}

.member-id {
  font-size: 0.75rem;
  color: var(--color-text-muted);
  font-weight: 600;
  opacity: 0.6;
}

/* États loading / empty */
.loading-state {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: var(--spacing-md);
  padding: var(--spacing-2xl);
  color: var(--color-text-muted);
}

.empty-state {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: var(--spacing-md);
  padding: var(--spacing-2xl);
  text-align: center;
}

.empty-icon {
  font-size: 4rem;
  margin-bottom: var(--spacing-sm);
}

/* Modal */
.modal-form {
  display: flex;
  flex-direction: column;
  gap: var(--spacing-md);
}

.modal-hint {
  font-size: 0.8rem;
  color: var(--color-text-muted);
  padding: 10px;
  background: var(--color-bg-input);
  border-radius: var(--radius-sm);
}

.modal-actions {
  display: flex;
  gap: var(--spacing-sm);
  justify-content: flex-end;
  margin-top: var(--spacing-sm);
}

/* ── Barre de filtres ─────────────────────────────────────────────── */
.filters-bar {
  display: flex;
  flex-wrap: wrap;
  gap: var(--spacing-sm);
  margin-bottom: var(--spacing-lg);
  align-items: center;
}
.filter-input  { flex: 1; min-width: 180px; max-width: 260px; padding: 8px 14px; }
.filter-select { min-width: 150px; max-width: 200px; padding: 8px 12px; }

/* ── Data Table ───────────────────────────────────────────────────── */
.data-table-wrapper {
  overflow-x: auto;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-lg);
  background: var(--color-bg-card);
}
.data-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.875rem;
}
.data-table thead tr {
  border-bottom: 1px solid var(--color-border);
}
.data-table th {
  padding: 12px 16px;
  text-align: left;
  font-size: 0.75rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  color: var(--color-text-muted);
  white-space: nowrap;
  background: var(--color-bg-secondary);
}
.data-table th.sortable { cursor: pointer; user-select: none; }
.data-table th.sortable:hover { color: var(--color-accent-light); }
.data-table td { padding: 12px 16px; vertical-align: middle; border-bottom: 1px solid var(--color-border); }
.data-row { transition: background var(--transition-fast); cursor: pointer; }
.data-row:hover { background: rgba(124, 92, 191, 0.06); }
.data-row:last-child td { border-bottom: none; }

.cell-task   { display: flex; align-items: center; gap: 8px; }
.cell-label-dot { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }
.cell-title  { font-weight: 600; color: var(--color-text-primary); }
.cell-assignee { display: flex; align-items: center; gap: 8px; }
.mini-avatar {
  width: 24px; height: 24px; border-radius: 50%;
  background: linear-gradient(135deg, var(--color-accent), var(--color-accent-light));
  display: flex; align-items: center; justify-content: center;
  font-size: 0.6rem; font-weight: 800; color: white; flex-shrink: 0;
}
.cell-note { font-size: 0.78rem; color: var(--color-text-secondary); font-style: italic; }
.deadline-cell { font-size: 0.78rem; font-weight: 600; padding: 3px 8px; border-radius: var(--radius-full); }
.deadline-cell.overdue  { background: rgba(248,113,113,0.15); color: #f87171; }
.deadline-cell.on-time  { background: rgba(16,185,129,0.12);  color: #10b981; }
.no-results { padding: var(--spacing-lg); text-align: center; color: var(--color-text-muted); }

/* ── Section Statistiques ────────────────────────────────────────── */
.stats-layout { display: flex; flex-direction: column; gap: var(--spacing-xl); }

.kpi-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
  gap: var(--spacing-md);
}
.kpi-card {
  background: var(--color-bg-card);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-lg);
  padding: var(--spacing-lg);
  text-align: center;
  transition: all var(--transition-normal);
}
.kpi-card:hover { transform: translateY(-2px); box-shadow: var(--shadow-md); }
.kpi-card.kpi-danger { border-color: rgba(248,113,113,0.3); }
.kpi-card.kpi-danger .kpi-value { color: #f87171; }
.kpi-card.kpi-muted .kpi-value  { color: var(--color-text-muted); }
.kpi-icon  { font-size: 2rem; margin-bottom: var(--spacing-sm); }
.kpi-value { font-size: 2.5rem; font-weight: 800; color: var(--color-accent-light); line-height: 1; }
.kpi-label { font-size: 0.8rem; color: var(--color-text-muted); margin-top: 6px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }

.charts-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
  gap: var(--spacing-xl);
}
.chart-card {
  background: var(--color-bg-card);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-lg);
  padding: var(--spacing-xl);
}
.chart-card h3 { font-size: 1rem; font-weight: 700; margin-bottom: var(--spacing-lg); }
.chart-container { position: relative; max-height: 300px; }

/* ── Toast global ────────────────────────────────────────────────── */
.global-toast {
  position: fixed;
  bottom: 28px;
  right: 28px;
  padding: 14px 22px;
  border-radius: var(--radius-lg);
  font-size: 0.9rem;
  font-weight: 600;
  z-index: 9999;
  box-shadow: 0 8px 32px rgba(0,0,0,0.4);
  display: flex;
  align-items: center;
  gap: 8px;
  max-width: 360px;
  animation: fadeIn 0.3s ease;
}
.toast-success {
  background: linear-gradient(135deg, rgba(16,185,129,0.2), rgba(16,185,129,0.1));
  border: 1px solid rgba(16,185,129,0.4);
  color: #4ade80;
}
.toast-error {
  background: linear-gradient(135deg, rgba(248,113,113,0.2), rgba(248,113,113,0.1));
  border: 1px solid rgba(248,113,113,0.4);
  color: #f87171;
}
.toast-enter-active,
.toast-leave-active { transition: all 0.3s ease; }
.toast-enter-from,
.toast-leave-to { opacity: 0; transform: translateY(20px) scale(0.95); }
</style>


