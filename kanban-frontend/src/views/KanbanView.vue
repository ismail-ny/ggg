<template>
  <!-- ================================================================
       KanbanView.vue — Vue principale du Kanban (Tableau + Drag & Drop)
       
       ARCHITECTURE :
       - Récupère le projet via GET /api/projects/{id}
       - Affiche les colonnes (statuts) de gauche à droite (triées par position)
       - Dans chaque colonne, affiche les cartes (tâches) du haut vers le bas
       - DRAG & DROP : HTML5 natif, déclenche PUT /api/taches/{id} silencieusement
       ================================================================ -->
  <div class="kanban-page">

    <!-- ── Navbar ─────────────────────────────────────────────────── -->
    <nav class="navbar">
      <div class="navbar-left">
        <button @click="router.push('/dashboard')" class="btn btn-ghost btn-sm">
          ← Retour
        </button>
        <div class="navbar-brand">
          <span class="logo-icon">⚡</span>
          <span v-if="project" class="project-name">{{ project.titre }}</span>
        </div>
      </div>
      <div class="navbar-right">
        <input v-model="searchQuery" type="text" class="form-input" placeholder="🔍 Rechercher une tâche..." style="width: 250px; padding: 6px 12px; border-radius: 20px; font-size: 0.85rem;" />
        <!-- Bouton ajouter colonne (admin seulement) -->
        <button v-if="authStore.isAdmin" @click="showAddColumnModal = true" class="btn btn-secondary btn-sm">
          ＋ Colonne
        </button>
        <button @click="openActivityDrawer" class="btn btn-ghost btn-sm" title="Journal d'activité">
          📜 Historique
        </button>
        <div class="user-avatar-sm">{{ userInitials }}</div>
        <button @click="handleLogout" class="btn btn-ghost btn-sm">
          🚪 Déconnexion
        </button>
      </div>
    </nav>

    <!-- ── Chargement ─────────────────────────────────────────────── -->
    <div v-if="isLoading" class="kanban-loading">
      <div class="loading-spinner" style="width:48px;height:48px;border-width:4px;"></div>
      <p>Chargement du Kanban...</p>
    </div>

    <!-- ── Board Kanban ───────────────────────────────────────────── -->
    <div v-else-if="project" class="kanban-board">

      <!-- Colonne : itère sur les statuts triés par position -->
      <div
        v-for="statut in project.statuts"
        :key="statut.id"
        class="kanban-column"
        :class="{ 'drag-over': dragOverColumnId === statut.id }"
        @dragover.prevent="onDragOver(statut.id)"
        @dragleave="onDragLeave"
        @drop="handleDrop(statut)"
      >
        <!-- En-tête de la colonne -->
        <div
          class="column-header"
          :draggable="authStore.isAdmin ? 'true' : 'false'"
          @dragstart="onColumnDragStart(statut, $event)"
          @dragend="onColumnDragEnd"
          :style="authStore.isAdmin ? 'cursor: grab' : ''"
        >
          <div class="column-header-left">
            <span v-if="authStore.isAdmin" class="column-drag-handle" title="Glisser pour réorganiser">⠿</span>
            <h3 class="column-title">{{ statut.titre }}</h3>
            <!-- Badge avec le nombre de tâches -->
            <span class="column-count">{{ statut.taches.length }}</span>
          </div>
          <!-- Actions colonne (admin) -->
          <div v-if="authStore.isAdmin" class="column-actions">
            <button @click="openEditColumn(statut)" class="btn-icon-sm" title="Renommer">✏️</button>
            <button @click="confirmDeleteColumn(statut)" class="btn-icon-sm btn-icon-danger-sm" title="Supprimer">×</button>
          </div>
        </div>

        <!-- Liste des tâches (cartes) -->
        <div class="column-cards">
          <div
            v-for="(tache, index) in filteredTasks(statut.taches)"
            :key="tache.id"
            class="task-card"
            :class="{ 'is-dragging': draggedTask?.id === tache.id, 'not-draggable': !authStore.isAdmin && (!tache.assignee || tache.assignee.id !== authStore.user?.id) }"
            :draggable="authStore.isAdmin || (tache.assignee && tache.assignee.id === authStore.user?.id) ? 'true' : 'false'"
            @dragstart="onDragStart(tache, statut, $event)"
            @dragend="onDragEnd"
          >
            <!-- Corps de la carte -->
            <div class="task-card-body">
              <div v-if="tache.label" class="task-label-band" :style="{ backgroundColor: tache.label }"></div>
              <!-- Badge priorité -->
              <div v-if="tache.priorite" :class="['priority-badge', 'priority-' + tache.priorite]">
                {{ priorityIcon(tache.priorite) }} {{ priorityLabel(tache.priorite) }}
              </div>
              <p class="task-title">{{ tache.titre }}</p>
              <p v-if="tache.description" class="task-desc">{{ tache.description }}</p>

              <!-- Sous-tâches cliquables inline -->
              <div v-if="tache.sous_taches && tache.sous_taches.length > 0" class="checklist-inline-section">
                <div class="checklist-progress">
                  <div class="checklist-progress-bar">
                    <div class="checklist-progress-fill" :style="{ width: getChecklistProgress(tache.sous_taches) + '%' }"></div>
                  </div>
                  <span class="checklist-progress-label">
                    ✓ {{ tache.sous_taches.filter(s => s.fait).length }}/{{ tache.sous_taches.length }}
                  </span>
                </div>
                <div class="checklist-items-inline">
                  <div
                    v-for="(item, idx) in tache.sous_taches.slice(0, 3)"
                    :key="idx"
                    class="checklist-item-inline"
                    @click.stop="toggleSubtask(tache, idx)"
                  >
                    <span :class="['checklist-inline-cb', item.fait ? 'checked' : '']">{{ item.fait ? '☑' : '☐' }}</span>
                    <span :class="['checklist-inline-text', item.fait ? 'done' : '']">{{ item.titre }}</span>
                  </div>
                  <div v-if="tache.sous_taches.length > 3" class="checklist-more">
                    +{{ tache.sous_taches.length - 3 }} autre{{ tache.sous_taches.length - 3 > 1 ? 's' : '' }}
                  </div>
                </div>
              </div>

              <!-- Affichage de la note d'avancement -->
              <div v-if="tache.note_avancement" class="task-avancement">
                <strong>📝 Avancement:</strong>
                <p>{{ tache.note_avancement }}</p>
              </div>
            </div>

            <!-- Badge assigné (si un membre est assigné) -->
            <div v-if="tache.assignee" class="task-assignee">
              <div class="assignee-avatar" :title="tache.assignee.nom">
                {{ tache.assignee.nom.split(' ').map(w => w[0]).join('').toUpperCase().slice(0, 2) }}
              </div>
              <span class="assignee-name">{{ tache.assignee.nom }}</span>
            </div>

            <!-- Footer de la carte avec actions -->
            <div class="task-card-footer">
              <span class="task-date">
                📅 {{ formatDate(tache.date_creation) }}
                <span v-if="tache.date_limite" class="task-deadline" :class="{'is-overdue': isOverdue(tache.date_limite)}">
                  ⚠️ {{ formatDate(tache.date_limite) }}
                </span>
              </span>
              <div class="task-actions-group">
                <!-- Bouton avancement (pour le membre assigné) -->
                <button v-if="tache.assignee && tache.assignee.id === authStore.user?.id" @click="openAvancement(tache)" class="btn-icon-sm btn-avancement" title="Mettre à jour l'avancement">📝</button>
                
                <div v-if="authStore.isAdmin" class="task-actions">
                  <button @click="openEditTask(tache, statut)" class="btn-icon-sm" title="Modifier">✏️</button>
                  <button @click="confirmDeleteTask(tache)" class="btn-icon-sm btn-icon-danger-sm" title="Supprimer">🗑️</button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Bouton "Ajouter une tâche" en bas de colonne -->
        <button
          v-if="authStore.isAdmin"
          class="add-task-btn"
          @click="openAddTask(statut)"
        >
          ＋ Ajouter une tâche
        </button>
      </div>

      <!-- Colonne vide pour "ajouter une colonne" (admin seulement) -->
      <div v-if="authStore.isAdmin" class="add-column-placeholder" @click="showAddColumnModal = true">
        <span>＋</span>
        <p>Nouvelle colonne</p>
      </div>
    </div>

    <!-- ── Modal : Ajouter une tâche ───────────────────────────── -->
    <div v-if="showAddTaskModal" class="modal-overlay" @click.self="showAddTaskModal = false">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title">➕ Nouvelle tâche</h2>
          <button class="modal-close" @click="showAddTaskModal = false">×</button>
        </div>
        <p class="modal-column-hint">
          Colonne : <strong>{{ targetStatut?.titre }}</strong>
        </p>
        <form @submit.prevent="createTask" class="modal-form">
          <div class="form-group">
            <label class="form-label">Titre de la tâche *</label>
            <input v-model="newTask.titre" type="text" class="form-input"
              placeholder="Ex : Corriger le bug de login" required autofocus />
          </div>
          <div class="form-group">
            <label class="form-label">Description</label>
            <textarea v-model="newTask.description" class="form-input" rows="3"
              placeholder="Détails optionnels..."></textarea>
          </div>
          <div class="form-group-row">
            <div class="form-group">
              <label class="form-label">🏷️ Étiquette (Couleur)</label>
              <input v-model="newTask.label" type="color" class="form-input color-picker" />
            </div>
            <div class="form-group">
              <label class="form-label">⏳ Date limite</label>
              <input v-model="newTask.date_limite" type="date" class="form-input" />
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">⚡ Priorité</label>
            <select v-model="newTask.priorite" class="form-input">
              <option :value="null">— Aucune —</option>
              <option value="haute">🔴 Haute</option>
              <option value="moyenne">🟡 Moyenne</option>
              <option value="faible">🟢 Faible</option>
            </select>
          </div>
          <!-- Sélecteur de membre assigné (admin seulement) -->
          <div v-if="authStore.isAdmin && members.length > 0" class="form-group">
            <label class="form-label">👤 Assigner à</label>
            <select v-model="newTask.assignee_id" class="form-input">
              <option :value="null">— Non assigné —</option>
              <option v-for="m in members" :key="m.id" :value="m.id">
                {{ m.nom }} ({{ m.email }})
              </option>
            </select>
          </div>
          <!-- Section Checklist -->
          <div class="form-group">
            <label class="form-label">☑️ Checklist (Sous-tâches)</label>
            <div class="checklist-editor">
              <div v-for="(item, idx) in newTask.sous_taches" :key="idx" class="checklist-item-editor">
                <input type="checkbox" v-model="item.fait" class="checklist-cb" />
                <input type="text" v-model="item.titre" class="form-input checklist-input" placeholder="Élément..." />
                <button type="button" @click="newTask.sous_taches.splice(idx,1)" class="btn-icon-sm btn-icon-danger-sm">×</button>
              </div>
              <button type="button" @click="newTask.sous_taches.push({titre:'', fait:false})" class="btn-add-checklist">＋ Ajouter un élément</button>
            </div>
          </div>
          <div class="modal-actions">
            <button type="button" class="btn btn-secondary" @click="showAddTaskModal = false">Annuler</button>
            <button type="submit" class="btn btn-primary" :disabled="isSubmitting">
              <span v-if="isSubmitting" class="loading-spinner"></span>
              <span v-else>Ajouter la tâche</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- ── Modal : Modifier une tâche ──────────────────────────── -->
    <div v-if="showEditTaskModal" class="modal-overlay" @click.self="showEditTaskModal = false">
      <div class="modal-content">
        <div class="modal-header">
          <h2 class="modal-title">✏️ Modifier la tâche</h2>
          <button class="modal-close" @click="showEditTaskModal = false">×</button>
        </div>
        <form @submit.prevent="updateTask" class="modal-form">
          
          <!-- Encart Lecture Seule : Assigné et Avancement -->
          <div style="background: rgba(124, 92, 191, 0.05); border: 1px solid rgba(124, 92, 191, 0.2); border-radius: 8px; padding: 12px; margin-bottom: 15px;">
            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px;">
              <span style="font-size: 0.85rem; color: var(--color-text-secondary);">👤 Actuellement assignée à :</span>
              <strong style="color: var(--color-text-primary);">{{ editTask.assignee_nom || 'Personne' }}</strong>
            </div>
            <div v-if="editTask.note_avancement" style="border-left: 2px solid var(--color-accent); padding-left: 8px;">
              <span style="font-size: 0.75rem; color: var(--color-accent-light); text-transform: uppercase; font-weight: 700;">📝 Note d'avancement du membre :</span>
              <p style="font-size: 0.85rem; color: var(--color-text-secondary); margin-top: 4px; white-space: pre-wrap;">{{ editTask.note_avancement }}</p>
            </div>
            <div v-else style="border-left: 2px solid var(--color-border); padding-left: 8px;">
              <span style="font-size: 0.75rem; color: var(--color-text-muted); text-transform: uppercase;">📝 Note d'avancement :</span>
              <p style="font-size: 0.85rem; color: var(--color-text-muted); margin-top: 4px; font-style: italic;">Le membre n'a pas encore reporté d'avancement.</p>
            </div>
          </div>

          <div class="form-group">
            <label class="form-label">Titre *</label>
            <input v-model="editTask.titre" type="text" class="form-input" required />
          </div>
          <div class="form-group">
            <label class="form-label">Description</label>
            <textarea v-model="editTask.description" class="form-input" rows="3"></textarea>
          </div>
          <div class="form-group-row">
            <div class="form-group">
              <label class="form-label">🏷️ Étiquette (Couleur)</label>
              <input v-model="editTask.label" type="color" class="form-input color-picker" />
            </div>
            <div class="form-group">
              <label class="form-label">⏳ Date limite</label>
              <input v-model="editTask.date_limite" type="date" class="form-input" />
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">⚡ Priorité</label>
            <select v-model="editTask.priorite" class="form-input">
              <option :value="null">— Aucune —</option>
              <option value="haute">🔴 Haute</option>
              <option value="moyenne">🟡 Moyenne</option>
              <option value="faible">🟢 Faible</option>
            </select>
          </div>
          <!-- Sélecteur de membre assigné (admin seulement) -->
          <div v-if="authStore.isAdmin && members.length > 0" class="form-group">
            <label class="form-label">👤 Assigner à</label>
            <select v-model="editTask.assignee_id" class="form-input">
              <option :value="null">— Non assigné —</option>
              <option v-for="m in members" :key="m.id" :value="m.id">
                {{ m.nom }} ({{ m.email }})
              </option>
            </select>
          </div>
          <!-- Section Checklist -->
          <div class="form-group">
            <label class="form-label">☑️ Checklist (Sous-tâches)</label>
            <div class="checklist-editor">
              <div v-for="(item, idx) in editTask.sous_taches" :key="idx" class="checklist-item-editor">
                <input type="checkbox" v-model="item.fait" class="checklist-cb" />
                <input type="text" v-model="item.titre" class="form-input checklist-input" placeholder="Élément..." />
                <button type="button" @click="editTask.sous_taches.splice(idx,1)" class="btn-icon-sm btn-icon-danger-sm">×</button>
              </div>
              <button type="button" @click="editTask.sous_taches.push({titre:'', fait:false})" class="btn-add-checklist">＋ Ajouter un élément</button>
            </div>
          </div>
          <div class="modal-actions">
            <button type="button" class="btn btn-secondary" @click="showEditTaskModal = false">Annuler</button>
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

    <!-- ── Modal : Ajouter une colonne ─────────────────────────── -->
    <div v-if="showAddColumnModal" class="modal-overlay" @click.self="showAddColumnModal = false">
      <div class="modal-content" style="max-width:380px">
        <div class="modal-header">
          <h2 class="modal-title">➕ Nouvelle colonne</h2>
          <button class="modal-close" @click="showAddColumnModal = false">×</button>
        </div>
        <form @submit.prevent="createColumn" class="modal-form">
          <div class="form-group">
            <label class="form-label">Nom de la colonne *</label>
            <input v-model="newColumnTitle" type="text" class="form-input"
              placeholder="Ex: En révision" required autofocus />
          </div>
          <div class="modal-actions">
            <button type="button" class="btn btn-secondary" @click="showAddColumnModal = false">Annuler</button>
            <button type="submit" class="btn btn-primary" :disabled="isSubmitting">
              <span v-if="isSubmitting" class="loading-spinner"></span>
              <span v-else>Créer</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- ── Modal : Modifier une colonne ────────────────────────── -->
    <div v-if="showEditColumnModal" class="modal-overlay" @click.self="showEditColumnModal = false">
      <div class="modal-content" style="max-width:380px">
        <div class="modal-header">
          <h2 class="modal-title">✏️ Renommer la colonne</h2>
          <button class="modal-close" @click="showEditColumnModal = false">×</button>
        </div>
        <form @submit.prevent="updateColumn" class="modal-form">
          <div class="form-group">
            <label class="form-label">Nouveau nom</label>
            <input v-model="editColumn.titre" type="text" class="form-input" required />
          </div>
          <div class="modal-actions">
            <button type="button" class="btn btn-secondary" @click="showEditColumnModal = false">Annuler</button>
            <button type="submit" class="btn btn-primary" :disabled="isSubmitting">
              <span v-if="isSubmitting" class="loading-spinner"></span>
              <span v-else>Sauvegarder</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Confirmation suppression tâche -->
    <div v-if="showDeleteTaskConfirm" class="modal-overlay" @click.self="showDeleteTaskConfirm = false">
      <div class="modal-content" style="max-width:360px">
        <div class="modal-header">
          <h2 class="modal-title">🗑️ Supprimer cette tâche ?</h2>
          <button class="modal-close" @click="showDeleteTaskConfirm = false">×</button>
        </div>
        <p style="margin-bottom:var(--spacing-lg)">
          La tâche <strong>"{{ taskToDelete?.titre }}"</strong> sera définitivement supprimée.
        </p>
        <div class="modal-actions">
          <button class="btn btn-secondary" @click="showDeleteTaskConfirm = false">Annuler</button>
          <button class="btn btn-danger" @click="deleteTask" :disabled="isSubmitting">
            <span v-if="isSubmitting" class="loading-spinner"></span>
            <span v-else>Supprimer</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Confirmation suppression colonne -->
    <div v-if="showDeleteColumnConfirm" class="modal-overlay" @click.self="showDeleteColumnConfirm = false">
      <div class="modal-content" style="max-width:360px">
        <div class="modal-header">
          <h2 class="modal-title">🗑️ Supprimer la colonne ?</h2>
          <button class="modal-close" @click="showDeleteColumnConfirm = false">×</button>
        </div>
        <p style="margin-bottom:var(--spacing-lg)">
          La colonne <strong>"{{ columnToDelete?.titre }}"</strong> et toutes ses tâches seront supprimées.
        </p>
        <div class="modal-actions">
          <button class="btn btn-secondary" @click="showDeleteColumnConfirm = false">Annuler</button>
          <button class="btn btn-danger" @click="deleteColumn" :disabled="isSubmitting">
            <span v-if="isSubmitting" class="loading-spinner"></span>
            <span v-else>Supprimer</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Toast de confirmation (succès / erreur) — système unifié -->
    <Transition name="toast">
      <div v-if="toast.show" :class="['drag-toast', toast.type === 'error' ? 'toast-kanban-error' : '']">
        {{ toast.message }}
      </div>
    </Transition>

    <!-- ── Drawer : Journal d'activité ─────────────────────────── -->
    <Transition name="drawer">
      <div v-if="showActivityDrawer" class="activity-drawer-overlay" @click.self="showActivityDrawer = false">
        <div class="activity-drawer">
          <div class="drawer-header">
            <h2 class="drawer-title">📜 Journal d'activité</h2>
            <button @click="showActivityDrawer = false" class="modal-close">×</button>
          </div>
          <div v-if="isLoadingActivities" class="drawer-loading">
            <div class="loading-spinner"></div>
            <p>Chargement...</p>
          </div>
          <div v-else-if="activities.length === 0" class="drawer-empty">
            <p>Aucune activité pour ce projet.</p>
          </div>
          <div v-else class="activity-timeline">
            <div v-for="act in activities" :key="act.id" class="activity-item">
              <div class="activity-icon">{{ getActivityIcon(act.action) }}</div>
              <div class="activity-content">
                <p class="activity-detail">{{ act.details }}</p>
                <span class="activity-meta">
                  <span v-if="act.utilisateur">👤 {{ act.utilisateur.nom }} · </span>
                  {{ formatRelativeDate(act.date_creation) }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </Transition>

  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import api from '../services/api'

const route     = useRoute()
const router    = useRouter()
const authStore = useAuthStore()

// ── État principal ───────────────────────────────────────────────────
const project      = ref(null)
const members      = ref([])   // Liste des membres pour l'assignation
const isLoading    = ref(true)
const isSubmitting = ref(false)
const searchQuery  = ref('')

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

// ── État Drag & Drop ─────────────────────────────────────────────────
const draggedTask = ref(null)
const dragSourceStatutId = ref(null)
const dragOverColumnId = ref(null)
const showToast = ref(false)
const draggedColumn = ref(null)

// ── État des modals ──────────────────────────────────────────────────
const showAddTaskModal        = ref(false)
const showEditTaskModal       = ref(false)
const showAddColumnModal      = ref(false)
const showEditColumnModal     = ref(false)
const showAvancementModal     = ref(false)
const showDeleteTaskConfirm   = ref(false)
const showDeleteColumnConfirm = ref(false)

const targetStatut   = ref(null)
const taskToDelete   = ref(null)
const columnToDelete = ref(null)

const newTask        = reactive({ titre: '', description: '', assignee_id: null, label: '#4f46e5', date_limite: '', sous_taches: [], priorite: null })
const editTask       = reactive({ id: null, titre: '', description: '', assignee_id: null, label: '#4f46e5', date_limite: '', assignee_nom: '', note_avancement: '', sous_taches: [], priorite: null })
const editAvancement = reactive({ id: null, texte: '' })
const newColumnTitle = ref('')
const editColumn     = reactive({ id: null, titre: '' })

// ── État Historique d'activité ─────────────────────────────────────────
const showActivityDrawer  = ref(false)
const activities          = ref([])
const isLoadingActivities = ref(false)

// ── Calculées ────────────────────────────────────────────────────────
const userInitials = computed(() => {
  const name = authStore.user?.nom || 'U'
  return name.split(' ').map(w => w[0]).join('').toUpperCase().slice(0, 2)
})

function filteredTasks(tasks) {
  let filtered = tasks;
  // Les membres non-admins ne voient que les tâches qui leur sont assignées
  if (!authStore.isAdmin) {
    filtered = filtered.filter(t => t.assignee?.id === authStore.user?.id)
  }
  if (!searchQuery.value) return filtered
  const q = searchQuery.value.toLowerCase()
  return filtered.filter(t => t.titre.toLowerCase().includes(q) || (t.description && t.description.toLowerCase().includes(q)))
}

// ── Cycle de vie ─────────────────────────────────────────────────────
onMounted(async () => {
  await fetchProject()
  // Charger la liste des membres si admin (pour le sélecteur d'assignation)
  if (authStore.isAdmin) {
    await fetchMembers()
  }
})

// ── Méthodes : Chargement ────────────────────────────────────────────

/**
 * Charge le projet complet avec ses statuts et tâches imbriquées.
 * Appel : GET /api/projects/{id}
 * Réponse : { id, titre, statuts: [{ id, titre, position, taches: [...] }] }
 */
async function fetchProject() {
  isLoading.value = true
  try {
    const response = await api.get(`/projects/${route.params.id}`)
    project.value  = response.data
  } catch (error) {
    console.error('Erreur lors du chargement du projet:', error)
    if (error.response?.status === 404) {
      router.push('/dashboard')
    }
  } finally {
    isLoading.value = false
  }
}

/**
 * Charge la liste des membres (pour le sélecteur d'assignation).
 * Uniquement accessible à l'admin via GET /api/utilisateurs.
 */
async function fetchMembers() {
  try {
    const response = await api.get('/utilisateurs')
    members.value = response.data
  } catch (error) {
    console.error('Impossible de charger les membres:', error)
  }
}

// ── Méthodes : Drag & Drop ───────────────────────────────────────────

/**
 * DRAG START — L'utilisateur commence à glisser une carte.
 * On mémorise la tâche et la colonne d'origine.
 *
 * @param {Object} tache  - La tâche déplacée
 * @param {Object} statut - La colonne d'origine
 */
function onDragStart(tache, statut, event) {
  // Vérification des droits : admin ou assigné à la tâche
  if (!authStore.isAdmin && (!tache.assignee || tache.assignee.id !== authStore.user?.id)) {
    event.preventDefault()
    return
  }
  draggedTask.value        = tache
  dragSourceStatutId.value = statut.id
}

/**
 * DRAG OVER — L'utilisateur survole une colonne.
 * Active le style "drop-zone" sur la colonne cible.
 *
 * @param {number} statutId - ID de la colonne survolée
 */
function onDragOver(statutId) {
  dragOverColumnId.value = statutId
}

/** DRAG LEAVE — L'utilisateur quitte une colonne sans y déposer. */
function onDragLeave() {
  dragOverColumnId.value = null
}

/** DRAG END — L'utilisateur relâche la souris (fin du glisser). */
function onDragEnd() {
  draggedTask.value        = null
  dragSourceStatutId.value = null
  dragOverColumnId.value   = null
}

// ── Drag & Drop COLONNES ────────────────────────────────────────────

function onColumnDragStart(statut, event) {
  draggedColumn.value = statut
  event.stopPropagation()
  event.dataTransfer.effectAllowed = 'move'
}

function onColumnDragEnd() {
  draggedColumn.value = null
  dragOverColumnId.value = null
}

async function handleDrop(targetStatut) {
  if (draggedColumn.value) {
    await onColumnDrop(targetStatut)
  } else {
    await onDrop(targetStatut.id)
  }
}

async function onColumnDrop(targetStatut) {
  dragOverColumnId.value = null
  if (!draggedColumn.value || draggedColumn.value.id === targetStatut.id) {
    draggedColumn.value = null
    return
  }

  const sourceStatut = draggedColumn.value
  draggedColumn.value = null

  const statuts = project.value.statuts
  const sourceIdx = statuts.findIndex(s => s.id === sourceStatut.id)
  const targetIdx = statuts.findIndex(s => s.id === targetStatut.id)

  // Mise à jour optimiste : échanger les positions dans le tableau
  const sourcePos = sourceStatut.position
  const targetPos = targetStatut.position
  statuts.splice(sourceIdx, 1)
  statuts.splice(targetIdx, 0, sourceStatut)
  sourceStatut.position = targetPos
  targetStatut.position = sourcePos

  try {
    await Promise.all([
      api.put(`/statuts/${sourceStatut.id}`, { position: targetPos }),
      api.put(`/statuts/${targetStatut.id}`, { position: sourcePos })
    ])
    showToastMsg('✅ Colonnes réorganisées !')
  } catch (error) {
    await fetchProject()
    showToastMsg('❌ Erreur lors de la réorganisation.', 'error')
  }
}

/**
 * DROP — L'utilisateur dépose la carte dans une colonne.
 * C'est ICI que la requête API est envoyée silencieusement.
 *
 * Flux :
 * 1. Identifier si la colonne cible est différente de l'origine
 * 2. Calculer la nouvelle position (fin de la colonne cible)
 * 3. Mise à jour optimiste de l'UI (sans attendre l'API)
 * 4. Appel silencieux : PUT /api/taches/{id} { statut_id, position }
 * 5. Si l'API échoue, on rollback l'UI
 *
 * @param {number} targetStatutId - ID de la colonne cible
 */
async function onDrop(targetStatutId) {
  dragOverColumnId.value = null

  // Ignorer si même colonne et pas de déplacement
  if (!draggedTask.value) return

  const task       = draggedTask.value
  const sourceId   = dragSourceStatutId.value

  // Réinitialiser l'état du drag
  draggedTask.value        = null
  dragSourceStatutId.value = null

  // Si drop dans la même colonne : pas d'appel API nécessaire
  if (sourceId === targetStatutId) return

  // Trouver les colonnes source et cible dans l'état local
  const sourceColumn = project.value.statuts.find(s => s.id === sourceId)
  const targetColumn = project.value.statuts.find(s => s.id === targetStatutId)

  if (!sourceColumn || !targetColumn) return

  // ── Mise à jour OPTIMISTE de l'UI ──────────────────────────────
  // On déplace la carte visuellement AVANT la réponse de l'API
  // pour une expérience utilisateur fluide (pas de "lag")
  const taskIndex = sourceColumn.taches.findIndex(t => t.id === task.id)
  if (taskIndex === -1) return

  // Retirer la tâche de la colonne source
  sourceColumn.taches.splice(taskIndex, 1)

  // Calculer la nouvelle position (fin de la colonne cible)
  const newPosition = targetColumn.taches.length

  // Ajouter la tâche en fin de la colonne cible
  const updatedTask = { ...task, statut_id: targetStatutId, position: newPosition }
  targetColumn.taches.push(updatedTask)

  // ── Appel API silencieux : PUT /api/taches/{id} ────────────────
  try {
    await api.put(`/taches/${task.id}`, {
      statut_id: targetStatutId,
      position:  newPosition
    })

    // Afficher la notification de succès
    showToast.value = true
    setTimeout(() => { showToast.value = false }, 2500)

  } catch (error) {
    // ── Rollback en cas d'erreur ──────────────────────────────
    // L'API a échoué : on restaure l'état précédent
    console.error('Erreur lors du déplacement de la tâche:', error)
    targetColumn.taches.pop()
    sourceColumn.taches.splice(taskIndex, 0, task)
    alert('Erreur lors du déplacement. Veuillez réessayer.')
  }
}

// ── Méthodes : Tâches ────────────────────────────────────────────────

// ── Sous-tâches cliquables ─────────────────────────────────────────

async function toggleSubtask(tache, idx) {
  const updatedSousTaches = JSON.parse(JSON.stringify(tache.sous_taches))
  updatedSousTaches[idx].fait = !updatedSousTaches[idx].fait
  // Mise à jour optimiste
  tache.sous_taches[idx].fait = updatedSousTaches[idx].fait
  try {
    await api.put(`/taches/${tache.id}`, { sous_taches: updatedSousTaches })
  } catch (error) {
    // Rollback
    tache.sous_taches[idx].fait = !updatedSousTaches[idx].fait
    showToastMsg('❌ Erreur lors de la mise à jour', 'error')
  }
}

// ── Utilitaires priorité ───────────────────────────────────────────

function priorityLabel(p) {
  return { haute: 'Haute', moyenne: 'Moyenne', faible: 'Faible' }[p] || ''
}
function priorityIcon(p) {
  return { haute: '🔴', moyenne: '🟡', faible: '🟢' }[p] || ''
}

/** Ouvre le modal d'ajout de tâche pour un statut donné */
function openAddTask(statut) {
  targetStatut.value     = statut
  newTask.titre          = ''
  newTask.description    = ''
  newTask.assignee_id    = null
  newTask.label          = '#4f46e5'
  newTask.date_limite    = ''
  newTask.sous_taches    = []
  newTask.priorite       = null
  showAddTaskModal.value = true
}

/** Crée une tâche via POST /api/taches */
async function createTask() {
  isSubmitting.value = true
  try {
    const response = await api.post('/taches', {
      titre:       newTask.titre,
      description: newTask.description,
      statut_id:   targetStatut.value.id,
      assignee_id: newTask.assignee_id || null,
      label:       newTask.label,
      date_limite: newTask.date_limite || null,
      sous_taches: newTask.sous_taches.filter(s => s.titre.trim()),
      priorite:    newTask.priorite || null
    })
    // Trouver l'assigné dans la liste locale
    const assignee = newTask.assignee_id
      ? members.value.find(m => m.id === newTask.assignee_id)
      : null
    // Ajouter la tâche localement (sans recharger tout le projet)
    targetStatut.value.taches.push({
      id:            response.data.id,
      titre:         newTask.titre,
      description:   newTask.description,
      position:      response.data.position,
      statut_id:     targetStatut.value.id,
      date_creation: new Date().toISOString(),
      label:         newTask.label,
      date_limite:   newTask.date_limite || null,
      sous_taches:   newTask.sous_taches.filter(s => s.titre.trim()),
      priorite:      newTask.priorite || null,
      assignee:      assignee ? { id: assignee.id, nom: assignee.nom } : null
    })
    showAddTaskModal.value = false
  } catch (error) {
    alert('Erreur lors de la création: ' + (error.response?.data?.error || error.message))
  } finally {
    isSubmitting.value = false
  }
}

/** Ouvre le modal de modification d'une tâche */
function openEditTask(tache, statut) {
  editTask.id          = tache.id
  editTask.titre       = tache.titre
  editTask.description = tache.description || ''
  editTask.assignee_id = tache.assignee?.id || null
  editTask.assignee_nom = tache.assignee?.nom || ''
  editTask.note_avancement = tache.note_avancement || ''
  editTask.label       = tache.label || '#4f46e5'
  editTask.date_limite = tache.date_limite ? tache.date_limite.split(' ')[0] : ''
  editTask.sous_taches = tache.sous_taches ? JSON.parse(JSON.stringify(tache.sous_taches)) : []
  editTask.priorite    = tache.priorite || null
  targetStatut.value   = statut
  showEditTaskModal.value = true
}

/** Met à jour le titre/description/assigné d'une tâche via PUT /api/taches/{id} */
async function updateTask() {
  isSubmitting.value = true
  try {
    await api.put(`/taches/${editTask.id}`, {
      titre:       editTask.titre,
      description: editTask.description,
      assignee_id: editTask.assignee_id !== undefined ? editTask.assignee_id : null,
      label:       editTask.label,
      date_limite: editTask.date_limite || null,
      sous_taches: editTask.sous_taches.filter(s => s.titre.trim()),
      priorite:    editTask.priorite || null
    })
    const assignee = editTask.assignee_id
      ? members.value.find(m => m.id === editTask.assignee_id)
      : null
    const statut = project.value.statuts.find(s => s.id === targetStatut.value.id)
    const tache  = statut?.taches.find(t => t.id === editTask.id)
    if (tache) {
      tache.titre       = editTask.titre
      tache.description = editTask.description
      tache.label       = editTask.label
      tache.date_limite = editTask.date_limite || null
      tache.assignee    = assignee ? { id: assignee.id, nom: assignee.nom } : null
      tache.sous_taches = editTask.sous_taches.filter(s => s.titre.trim())
      tache.priorite    = editTask.priorite || null
    }
    showEditTaskModal.value = false
    showToastMsg('✅ Tâche mise à jour !')
  } catch (error) {
    showToastMsg('❌ Erreur : ' + (error.response?.data?.error || error.message), 'error')
  } finally {
    isSubmitting.value = false
  }
}

/** Ouvre le modal d'avancement pour le membre assigné */
function openAvancement(tache) {
  editAvancement.id = tache.id
  editAvancement.texte = tache.note_avancement || ''
  showAvancementModal.value = true
}

/** Met à jour UNIQUEMENT la note d'avancement via PUT /api/taches/{id} */
async function updateAvancement() {
  isSubmitting.value = true
  try {
    await api.put(`/taches/${editAvancement.id}`, {
      note_avancement: editAvancement.texte
    })
    for (const statut of project.value.statuts) {
      const tache = statut.taches.find(t => t.id === editAvancement.id)
      if (tache) { tache.note_avancement = editAvancement.texte; break }
    }
    showAvancementModal.value = false
    showToastMsg('✅ Avancement mis à jour !')
  } catch (error) {
    showToastMsg('❌ Erreur : ' + (error.response?.data?.error || error.message), 'error')
  } finally {
    isSubmitting.value = false
  }
}

/** Affiche la confirmation de suppression d'une tâche */
function confirmDeleteTask(tache) {
  taskToDelete.value           = tache
  showDeleteTaskConfirm.value  = true
}

/** Supprime une tâche via DELETE /api/taches/{id} */
async function deleteTask() {
  isSubmitting.value = true
  const titre = taskToDelete.value?.titre
  try {
    await api.delete(`/taches/${taskToDelete.value.id}`)
    for (const statut of project.value.statuts) {
      const index = statut.taches.findIndex(t => t.id === taskToDelete.value.id)
      if (index !== -1) { statut.taches.splice(index, 1); break }
    }
    showDeleteTaskConfirm.value = false
    taskToDelete.value          = null
    showToastMsg(`🗑️ Tâche "${titre}" supprimée.`)
  } catch (error) {
    showToastMsg('❌ Erreur : ' + (error.response?.data?.error || error.message), 'error')
  } finally {
    isSubmitting.value = false
  }
}

// ── Méthodes : Colonnes ──────────────────────────────────────────────

/** Crée une nouvelle colonne via POST /api/statuts */
async function createColumn() {
  isSubmitting.value = true
  try {
    const response = await api.post('/statuts', {
      titre:      newColumnTitle.value,
      project_id: project.value.id
    })
    project.value.statuts.push({
      id:       response.data.id,
      titre:    newColumnTitle.value,
      position: response.data.position,
      taches:   []
    })
    showAddColumnModal.value = false
    const titre = newColumnTitle.value
    newColumnTitle.value     = ''
    showToastMsg(`✅ Colonne «${titre}» créée !`)
  } catch (error) {
    showToastMsg('❌ Erreur : ' + (error.response?.data?.error || error.message), 'error')
  } finally {
    isSubmitting.value = false
  }
}

/** Ouvre le modal de renommage d'une colonne */
function openEditColumn(statut) {
  editColumn.id    = statut.id
  editColumn.titre = statut.titre
  showEditColumnModal.value = true
}

/** Met à jour le titre d'une colonne via PUT /api/statuts/{id} */
async function updateColumn() {
  isSubmitting.value = true
  try {
    await api.put(`/statuts/${editColumn.id}`, { titre: editColumn.titre })
    const statut = project.value.statuts.find(s => s.id === editColumn.id)
    if (statut) statut.titre = editColumn.titre
    showEditColumnModal.value = false
    showToastMsg(`✅ Colonne renommée en «${editColumn.titre}»`)
  } catch (error) {
    showToastMsg('❌ Erreur : ' + (error.response?.data?.error || error.message), 'error')
  } finally {
    isSubmitting.value = false
  }
}

/** Affiche la confirmation de suppression d'une colonne */
function confirmDeleteColumn(statut) {
  columnToDelete.value             = statut
  showDeleteColumnConfirm.value    = true
}

/** Supprime une colonne via DELETE /api/statuts/{id} */
async function deleteColumn() {
  isSubmitting.value = true
  const titre = columnToDelete.value?.titre
  try {
    await api.delete(`/statuts/${columnToDelete.value.id}`)
    const index = project.value.statuts.findIndex(s => s.id === columnToDelete.value.id)
    if (index !== -1) project.value.statuts.splice(index, 1)
    showDeleteColumnConfirm.value = false
    columnToDelete.value          = null
    showToastMsg(`🗑️ Colonne «${titre}» supprimée.`)
  } catch (error) {
    showToastMsg('❌ Erreur : ' + (error.response?.data?.error || error.message), 'error')
  } finally {
    isSubmitting.value = false
  }
}

// ── Utilitaires ──────────────────────────────────────────────────────

function formatDate(dateStr) {
  if (!dateStr) return 'Date inconnue'
  const date = new Date(dateStr)
  if (isNaN(date)) return 'Date invalide'
  return date.toLocaleDateString('fr-FR', {
    day: 'numeric', month: 'short'
  })
}

function isOverdue(dateStr) {
  if (!dateStr) return false;
  const today = new Date();
  today.setHours(0,0,0,0);
  const limit = new Date(dateStr);
  return limit < today;
}

function handleLogout() {
  authStore.logout()
  router.push('/login')
}

// ── Journal d'activité ─────────────────────────────────────────────────

async function openActivityDrawer() {
  showActivityDrawer.value = true
  isLoadingActivities.value = true
  try {
    const res = await api.get(`/projects/${route.params.id}/activities`)
    activities.value = res.data
  } catch (e) {
    console.error('Erreur chargement activités', e)
  } finally {
    isLoadingActivities.value = false
  }
}

function getActivityIcon(action) {
  const icons = {
    'Création': '➕',
    'Déplacement': '➡️',
    'Assignation': '👤',
    'Désassignation': '🔒',
    'Avancement': '📝',
    'Modification': '✏️',
  }
  return icons[action] || '🔔'
}

function formatRelativeDate(dateStr) {
  if (!dateStr) return ''
  const date = new Date(dateStr)
  const now = new Date()
  const diffMs = now - date
  const diffMins = Math.floor(diffMs / 60000)
  const diffHours = Math.floor(diffMins / 60)
  const diffDays = Math.floor(diffHours / 24)
  if (diffMins < 1)  return 'à l\'instant'
  if (diffMins < 60) return `il y a ${diffMins} min`
  if (diffHours < 24) return `il y a ${diffHours}h`
  if (diffDays < 7)  return `il y a ${diffDays}j`
  return date.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' })
}

// ── Checklists ──────────────────────────────────────────────────────────

function getChecklistProgress(sousTaches) {
  if (!sousTaches || sousTaches.length === 0) return 0
  const done = sousTaches.filter(s => s.fait).length
  return Math.round((done / sousTaches.length) * 100)
}
</script>

<style scoped>
/* ── Layout Kanban ───────────────────────────────────────────────── */
.kanban-page {
  display: flex;
  flex-direction: column;
  height: 100vh;
  background: var(--color-bg-primary);
  overflow: hidden;
}

/* Navbar */
.navbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 12px var(--spacing-lg);
  background: var(--color-bg-secondary);
  border-bottom: 1px solid var(--color-border);
  flex-shrink: 0;
  z-index: 10;
}

.navbar-left, .navbar-right {
  display: flex;
  align-items: center;
  gap: var(--spacing-sm);
}

.project-name {
  font-size: 1rem;
  font-weight: 700;
  color: var(--color-text-primary);
}

.user-avatar-sm {
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--color-accent), var(--color-accent-light));
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.7rem;
  font-weight: 700;
  color: white;
}

/* Chargement */
.kanban-loading {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: var(--spacing-md);
  flex: 1;
  justify-content: center;
  color: var(--color-text-muted);
}

/* ── Board ──────────────────────────────────────────────────────── */
.kanban-board {
  display: flex;
  flex-direction: row;
  gap: var(--spacing-md);
  padding: var(--spacing-lg);
  overflow-x: auto;       /* Scroll horizontal si trop de colonnes */
  flex: 1;
  align-items: flex-start;
}

/* ── Colonnes ───────────────────────────────────────────────────── */
.kanban-column {
  background: var(--color-bg-column);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-lg);
  width: 300px;
  min-width: 300px;
  max-height: calc(100vh - 120px);
  display: flex;
  flex-direction: column;
  transition: all var(--transition-normal);
  flex-shrink: 0;
}

/* Style quand on survole la colonne avec une carte */
.kanban-column.drag-over {
  border-color: var(--color-accent);
  background: rgba(124, 92, 191, 0.08);
  box-shadow: 0 0 0 2px var(--color-accent-glow), var(--shadow-glow);
  transform: scale(1.01);
}

/* En-tête de colonne */
.column-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: var(--spacing-md);
  border-bottom: 1px solid var(--color-border);
  flex-shrink: 0;
}

.column-header-left {
  display: flex;
  align-items: center;
  gap: var(--spacing-sm);
}

.column-title {
  font-size: 0.9rem;
  font-weight: 700;
  margin: 0;
  color: var(--color-text-primary);
}

/* Badge compteur de tâches */
.column-count {
  background: var(--color-bg-input);
  color: var(--color-text-muted);
  font-size: 0.75rem;
  font-weight: 700;
  padding: 2px 8px;
  border-radius: var(--radius-full);
  border: 1px solid var(--color-border);
}

.column-actions {
  display: flex;
  gap: 4px;
  opacity: 0;
  transition: opacity var(--transition-fast);
}

.kanban-column:hover .column-actions {
  opacity: 1;
}

/* Liste des cartes — scrollable verticalement */
.column-cards {
  flex: 1;
  overflow-y: auto;
  padding: var(--spacing-sm);
  display: flex;
  flex-direction: column;
  gap: var(--spacing-sm);
  min-height: 40px; /* Zone de drop minimale */
}

/* ── Cartes (Tâches) ────────────────────────────────────────────── */
.task-card {
  background: var(--color-bg-card);
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  padding: var(--spacing-sm) var(--spacing-md);
  cursor: grab;
  transition: all var(--transition-normal);
  user-select: none;
}

.task-card:hover {
  border-color: rgba(124, 92, 191, 0.4);
  box-shadow: var(--shadow-sm);
  transform: translateY(-1px);
}

.task-card:active {
  cursor: grabbing;
}

/* Style pendant le glisser */
.task-card.is-dragging {
  opacity: 0.4;
  transform: scale(0.97);
}

.task-card-body {
  margin-bottom: var(--spacing-sm);
}

.task-title {
  font-size: 0.875rem;
  font-weight: 600;
  color: var(--color-text-primary);
  margin-bottom: 4px;
  line-height: 1.4;
}

.task-desc {
  font-size: 0.775rem;
  color: var(--color-text-muted);
  overflow: hidden;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  line-height: 1.4;
}

.task-card-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

/* ── Assigné ─────────────────────────────────────────────────────── */
.task-assignee {
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 4px 0;
  margin-bottom: 4px;
}

.assignee-avatar {
  width: 22px;
  height: 22px;
  border-radius: 50%;
  background: linear-gradient(135deg, #7c5cbf, #a78bfa);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.6rem;
  font-weight: 800;
  color: white;
  flex-shrink: 0;
}

.assignee-name {
  font-size: 0.72rem;
  color: var(--color-accent-light);
  font-weight: 600;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.task-date {
  font-size: 0.7rem;
  color: var(--color-text-muted);
}

.task-actions {
  display: flex;
  gap: 4px;
  opacity: 0;
  transition: opacity var(--transition-fast);
}

.task-card:hover .task-actions {
  opacity: 1;
}

/* Boutons icônes petits */
.btn-icon-sm {
  background: none;
  border: none;
  cursor: pointer;
  padding: 2px 4px;
  border-radius: 4px;
  font-size: 0.75rem;
  transition: background var(--transition-fast);
}

.btn-icon-sm:hover { background: var(--color-bg-input); }
.btn-icon-danger-sm:hover { background: rgba(248, 113, 113, 0.15); }

/* ── Bouton ajouter tâche ───────────────────────────────────────── */
.add-task-btn {
  margin: var(--spacing-sm);
  padding: 8px var(--spacing-md);
  background: transparent;
  border: 1px dashed var(--color-border);
  border-radius: var(--radius-md);
  color: var(--color-text-muted);
  cursor: pointer;
  font-size: 0.8rem;
  font-family: inherit;
  transition: all var(--transition-normal);
  text-align: left;
  flex-shrink: 0;
}

.add-task-btn:hover {
  background: var(--color-bg-input);
  border-color: var(--color-accent);
  color: var(--color-accent-light);
}

/* ── Placeholder "ajouter une colonne" ─────────────────────────── */
.add-column-placeholder {
  width: 260px;
  min-width: 260px;
  height: 120px;
  border: 2px dashed var(--color-border);
  border-radius: var(--radius-lg);
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: var(--spacing-sm);
  cursor: pointer;
  transition: all var(--transition-normal);
  color: var(--color-text-muted);
  flex-shrink: 0;
}

.add-column-placeholder span {
  font-size: 2rem;
  line-height: 1;
}

.add-column-placeholder p {
  font-size: 0.85rem;
  font-weight: 500;
  color: inherit;
}

.add-column-placeholder:hover {
  border-color: var(--color-accent);
  color: var(--color-accent-light);
  background: rgba(124, 92, 191, 0.05);
}

/* Modal hint */
.modal-column-hint {
  font-size: 0.85rem;
  color: var(--color-text-muted);
  margin-bottom: var(--spacing-md);
  padding: 8px 12px;
  background: var(--color-bg-input);
  border-radius: var(--radius-sm);
}

.modal-form {
  display: flex;
  flex-direction: column;
  gap: var(--spacing-md);
}

.modal-actions {
  display: flex;
  gap: var(--spacing-sm);
  justify-content: flex-end;
}

/* ── Toast notification drag & drop ────────────────────────────── */
.drag-toast {
  position: fixed;
  bottom: var(--spacing-xl);
  right: var(--spacing-xl);
  background: rgba(74, 222, 128, 0.15);
  border: 1px solid rgba(74, 222, 128, 0.4);
  color: var(--color-success);
  padding: 12px 20px;
  border-radius: var(--radius-md);
  font-size: 0.875rem;
  font-weight: 600;
  box-shadow: var(--shadow-md);
  z-index: 9999;
}

/* Transition Vue pour le toast */
.toast-enter-active, .toast-leave-active {
  transition: all 0.3s ease;
}

.toast-enter-from, .toast-leave-to {
  opacity: 0;
  transform: translateY(20px);
}

/* ── Nouveaux Styles (Labels et Dates) ────────────────────────── */
.task-label-band {
  height: 6px;
  width: 100%;
  border-radius: 4px;
  margin-bottom: 8px;
}

.task-deadline {
  font-size: 0.75rem;
  padding: 2px 6px;
  border-radius: 4px;
  background: rgba(255, 255, 255, 0.1);
  color: var(--color-text-muted);
}

.task-deadline.is-overdue {
  background: rgba(239, 68, 68, 0.2);
  color: #f87171;
  font-weight: 600;
}

.form-group-row {
  display: flex;
  gap: var(--spacing-md);
}

.form-group-row .form-group {
  flex: 1;
}

.color-picker {
  padding: 0;
  height: 36px;
  cursor: pointer;
}

/* Actions et Avancement */
.task-actions-group {
  display: flex;
  align-items: center;
  gap: var(--spacing-sm);
}

.btn-avancement {
  background: rgba(124, 92, 191, 0.1);
  color: var(--color-accent-light);
  border: 1px solid rgba(124, 92, 191, 0.3);
}

.btn-avancement:hover {
  background: rgba(124, 92, 191, 0.2);
}

.task-avancement {
  margin-top: 8px;
  padding: 8px;
  background: rgba(124, 92, 191, 0.08);
  border-left: 2px solid var(--color-accent);
  border-radius: 4px;
  font-size: 0.85rem;
}
.task-avancement strong {
  color: var(--color-accent-light);
  font-size: 0.75rem;
  text-transform: uppercase;
}
.task-avancement p {
  color: var(--color-text-secondary);
  margin-top: 2px;
}

/* ── Checklist : Barre de progression sur la carte ──────────────── */
.checklist-progress {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 6px 0;
}

.checklist-progress-bar {
  flex: 1;
  height: 5px;
  background: var(--color-bg-input);
  border-radius: var(--radius-full);
  overflow: hidden;
}

.checklist-progress-fill {
  height: 100%;
  background: linear-gradient(90deg, var(--color-accent), var(--color-accent-light));
  border-radius: var(--radius-full);
  transition: width var(--transition-normal);
}

.checklist-progress-label {
  font-size: 0.68rem;
  font-weight: 700;
  color: var(--color-accent-light);
  white-space: nowrap;
}

/* ── Checklist : Éditeur dans les modales ───────────────────────── */
.checklist-editor {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 10px;
  background: var(--color-bg-input);
  border-radius: var(--radius-md);
  border: 1px solid var(--color-border);
}

.checklist-item-editor {
  display: flex;
  align-items: center;
  gap: 8px;
}

.checklist-cb {
  width: 16px;
  height: 16px;
  accent-color: var(--color-accent);
  cursor: pointer;
  flex-shrink: 0;
}

.checklist-input {
  flex: 1;
  padding: 6px 10px;
  font-size: 0.85rem;
}

.btn-add-checklist {
  background: none;
  border: 1px dashed var(--color-border);
  border-radius: var(--radius-sm);
  color: var(--color-text-muted);
  cursor: pointer;
  font-family: inherit;
  font-size: 0.8rem;
  padding: 6px 10px;
  text-align: left;
  transition: all var(--transition-fast);
  margin-top: 4px;
}
.btn-add-checklist:hover {
  border-color: var(--color-accent);
  color: var(--color-accent-light);
  background: rgba(124, 92, 191, 0.05);
}

/* ── Drawer d'activité ──────────────────────────────────────────── */
.activity-drawer-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.5);
  backdrop-filter: blur(3px);
  z-index: 2000;
  display: flex;
  justify-content: flex-end;
}

.activity-drawer {
  width: 380px;
  max-width: 90vw;
  height: 100%;
  background: var(--color-bg-secondary);
  border-left: 1px solid var(--color-border);
  display: flex;
  flex-direction: column;
  box-shadow: -8px 0 40px rgba(0, 0, 0, 0.4);
  overflow: hidden;
}

.drawer-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: var(--spacing-lg);
  border-bottom: 1px solid var(--color-border);
  flex-shrink: 0;
}

.drawer-title {
  font-size: 1rem;
  font-weight: 700;
}

.drawer-loading, .drawer-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: var(--spacing-md);
  padding: var(--spacing-xl);
  color: var(--color-text-muted);
}

.activity-timeline {
  flex: 1;
  overflow-y: auto;
  padding: var(--spacing-md);
  display: flex;
  flex-direction: column;
  gap: 0;
}

.activity-item {
  display: flex;
  gap: var(--spacing-sm);
  padding: var(--spacing-sm) 0;
  border-bottom: 1px solid var(--color-border);
  position: relative;
}

.activity-item:last-child { border-bottom: none; }

.activity-icon {
  font-size: 1rem;
  width: 28px;
  height: 28px;
  background: var(--color-bg-input);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  margin-top: 2px;
}

.activity-content {
  flex: 1;
  min-width: 0;
}

.activity-detail {
  font-size: 0.83rem;
  color: var(--color-text-primary);
  line-height: 1.4;
  margin-bottom: 3px;
}

.activity-meta {
  font-size: 0.72rem;
  color: var(--color-text-muted);
}

/* Transition drawer */
.drawer-enter-active, .drawer-leave-active {
  transition: opacity 0.25s ease;
}
.drawer-enter-active .activity-drawer,
.drawer-leave-active .activity-drawer {
  transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}
.drawer-enter-from { opacity: 0; }
.drawer-leave-to   { opacity: 0; }
.drawer-enter-from .activity-drawer { transform: translateX(100%); }
.drawer-leave-to .activity-drawer   { transform: translateX(100%); }

/* Variante erreur du toast */
.drag-toast.toast-kanban-error {
  background: linear-gradient(135deg, rgba(248,113,113,0.25), rgba(248,113,113,0.15));
  border-color: rgba(248, 113, 113, 0.5);
  color: #f87171;
}

/* ── Badge de priorité ──────────────────────────────────────────── */
.priority-badge {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  font-size: 0.65rem;
  font-weight: 700;
  padding: 2px 8px;
  border-radius: var(--radius-full);
  margin-bottom: 5px;
  text-transform: uppercase;
  letter-spacing: 0.4px;
}
.priority-haute   { background: rgba(239,68,68,0.18); color: #f87171; border: 1px solid rgba(239,68,68,0.35); }
.priority-moyenne { background: rgba(245,158,11,0.18); color: #fbbf24; border: 1px solid rgba(245,158,11,0.35); }
.priority-faible  { background: rgba(16,185,129,0.18); color: #34d399; border: 1px solid rgba(16,185,129,0.35); }

/* ── Sous-tâches inline cliquables ──────────────────────────────── */
.checklist-inline-section { margin: 6px 0; }

.checklist-items-inline {
  margin-top: 5px;
  display: flex;
  flex-direction: column;
  gap: 3px;
}

.checklist-item-inline {
  display: flex;
  align-items: center;
  gap: 6px;
  cursor: pointer;
  padding: 2px 4px;
  border-radius: 4px;
  transition: background var(--transition-fast);
}
.checklist-item-inline:hover { background: var(--color-bg-input); }

.checklist-inline-cb {
  font-size: 0.9rem;
  color: var(--color-accent-light);
  flex-shrink: 0;
  line-height: 1;
}
.checklist-inline-cb.checked { color: var(--color-success); }

.checklist-inline-text {
  font-size: 0.75rem;
  color: var(--color-text-secondary);
  line-height: 1.3;
}
.checklist-inline-text.done {
  text-decoration: line-through;
  color: var(--color-text-muted);
}

.checklist-more {
  font-size: 0.68rem;
  color: var(--color-text-muted);
  font-style: italic;
  padding: 0 4px;
}

/* ── Drag colonnes ──────────────────────────────────────────────── */
.column-drag-handle {
  font-size: 1rem;
  color: var(--color-text-muted);
  cursor: grab;
  opacity: 0;
  transition: opacity var(--transition-fast);
}
.kanban-column:hover .column-drag-handle { opacity: 1; }
</style>


