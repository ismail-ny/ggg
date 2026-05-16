<?php

namespace App\Controller;

use App\Entity\ActivityLog;
use App\Entity\Tache;
use App\Repository\StatutRepository;
use App\Repository\TacheRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * TacheController — API REST pour la gestion des Tâches (Cartes Kanban).
 *
 * Routes exposées :
 *   GET    /api/taches?statut_id={id}  → Liste les tâches d'un statut
 *   POST   /api/taches                 → Crée une nouvelle tâche
 *   GET    /api/taches/{id}            → Détail d'une tâche
 *   PUT    /api/taches/{id}            → ⚡ DRAG & DROP + modification + assignation
 *   DELETE /api/taches/{id}            → Supprime une tâche
 */
#[Route('/api/taches', name: 'api_taches_')]
class TacheController extends AbstractController
{
    /**
     * GET /api/taches?statut_id={id}
     * Retourne les tâches d'une colonne, triées par position.
     * Inclut le membre assigné si présent.
     */
    #[Route('', name: 'list', methods: ['GET'])]
    public function list(Request $request, StatutRepository $statutRepo, TacheRepository $tacheRepo): JsonResponse
    {
        $statutId = $request->query->get('statut_id');

        if (!$statutId) {
            return $this->json(['error' => 'Le paramètre statut_id est requis.'], Response::HTTP_BAD_REQUEST);
        }

        $statut = $statutRepo->find($statutId);
        if (!$statut) {
            return $this->json(['error' => 'Statut introuvable.'], Response::HTTP_NOT_FOUND);
        }

        $taches = $tacheRepo->findByStatutOrderedByPosition($statut);

        $data = array_map(fn(Tache $t) => [
            'id'            => $t->getId(),
            'titre'         => $t->getTitre(),
            'description'   => $t->getDescription(),
            'position'      => $t->getPosition(),
            'statut_id'     => $t->getStatut()->getId(),
            'date_creation' => $t->getDateCreation()->format('Y-m-d H:i:s'),
            'label'         => $t->getLabel(),
            'date_limite'   => $t->getDateLimite() ? $t->getDateLimite()->format('Y-m-d H:i:s') : null,
            'note_avancement'=> $t->getNoteAvancement(),
            'sous_taches'   => $t->getSousTaches(),
            'priorite'      => $t->getPriorite(),
            'assignee'      => $t->getAssignee() ? [
                'id'  => $t->getAssignee()->getId(),
                'nom' => $t->getAssignee()->getNom(),
            ] : null,
        ], $taches);

        return $this->json($data);
    }

    /**
     * GET /api/taches/mes-taches
     * Retourne toutes les tâches assignées à l'utilisateur connecté.
     */
    #[Route('/mes-taches', name: 'my_tasks', methods: ['GET'])]
    public function myTasks(TacheRepository $tacheRepo): JsonResponse
    {
        $user = $this->getUser();
        if (!$user) {
            return $this->json(['error' => 'Non autorisé'], Response::HTTP_UNAUTHORIZED);
        }

        $taches = $tacheRepo->findBy(['assignee' => $user]);

        $data = array_map(fn(Tache $t) => [
            'id'            => $t->getId(),
            'titre'         => $t->getTitre(),
            'description'   => $t->getDescription(),
            'label'         => $t->getLabel(),
            'date_limite'   => $t->getDateLimite() ? $t->getDateLimite()->format('Y-m-d H:i:s') : null,
            'note_avancement'=> $t->getNoteAvancement(),
            'statut_titre'  => $t->getStatut()->getTitre(),
            'project_id'    => $t->getStatut()->getProject()->getId(),
            'project_titre' => $t->getStatut()->getProject()->getTitre(),
            'date_creation' => $t->getDateCreation()->format('Y-m-d H:i:s'),
        ], $taches);

        return $this->json($data);
    }

    /**
     * GET /api/taches/all
     * Retourne TOUTES les tâches de l'application (pour l'Administrateur).
     */
    #[Route('/all', name: 'all_tasks', methods: ['GET'])]
    public function allTasks(TacheRepository $tacheRepo): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN', null, 'Seul un administrateur peut voir toutes les tâches.');

        $taches = $tacheRepo->findAll();

        $data = array_map(fn(Tache $t) => [
            'id'            => $t->getId(),
            'titre'         => $t->getTitre(),
            'description'   => $t->getDescription(),
            'label'         => $t->getLabel(),
            'date_limite'   => $t->getDateLimite() ? $t->getDateLimite()->format('Y-m-d H:i:s') : null,
            'note_avancement'=> $t->getNoteAvancement(),
            'statut_titre'  => $t->getStatut()->getTitre(),
            'project_id'    => $t->getStatut()->getProject()->getId(),
            'project_titre' => $t->getStatut()->getProject()->getTitre(),
            'date_creation' => $t->getDateCreation()->format('Y-m-d H:i:s'),
            'assignee'      => $t->getAssignee() ? [
                'id'  => $t->getAssignee()->getId(),
                'nom' => $t->getAssignee()->getNom(),
            ] : null,
        ], $taches);

        return $this->json($data);
    }

    /**
     * POST /api/taches
     * Crée une nouvelle tâche dans une colonne.
     * Accepte un champ optionnel assignee_id pour assigner un membre.
     *
     * Body JSON attendu :
     * {
     *   "titre": "Corriger le bug #42",
     *   "description": "Description optionnelle",
     *   "statut_id": 1,
     *   "assignee_id": 3   ← optionnel
     * }
     */
    #[Route('', name: 'create', methods: ['POST'])]
    public function create(
        Request $request,
        EntityManagerInterface $em,
        StatutRepository $statutRepo,
        TacheRepository $tacheRepo,
        UtilisateurRepository $utilisateurRepo
    ): JsonResponse {
        $this->denyAccessUnlessGranted('ROLE_ADMIN', null, 'Seul un administrateur peut créer des tâches.');
        
        $data = json_decode($request->getContent(), true);

        if (empty($data['titre']) || empty($data['statut_id'])) {
            return $this->json(['error' => 'Les champs titre et statut_id sont obligatoires.'], Response::HTTP_BAD_REQUEST);
        }

        $statut = $statutRepo->find($data['statut_id']);
        if (!$statut) {
            return $this->json(['error' => 'Statut introuvable.'], Response::HTTP_NOT_FOUND);
        }

        // Calculer la position (toujours ajouté à la fin de la colonne)
        $maxPosition = $tacheRepo->findMaxPositionInStatut($statut);

        $tache = new Tache();
        $tache->setTitre($data['titre']);
        $tache->setDescription($data['description'] ?? null);
        $tache->setLabel($data['label'] ?? null);
        if (!empty($data['date_limite'])) {
            try {
                $tache->setDateLimite(new \DateTime($data['date_limite']));
            } catch (\Exception $e) {}
        }
        $tache->setNoteAvancement($data['note_avancement'] ?? null);
        $tache->setSousTaches($data['sous_taches'] ?? []);
        $tache->setPriorite($data['priorite'] ?? null);
        $tache->setPosition($maxPosition + 1);
        $tache->setStatut($statut);

        // Assignation d'un membre (optionnel)
        if (!empty($data['assignee_id'])) {
            $assignee = $utilisateurRepo->find($data['assignee_id']);
            if ($assignee) {
                $tache->setAssignee($assignee);
            }
        }

        $em->persist($tache);

        // ── Journal d'activité : Création
        $log = new ActivityLog();
        $log->setProject($statut->getProject());
        $log->setUtilisateur($this->getUser());
        $log->setAction('Création');
        $assigneeNom = $tache->getAssignee() ? ' assignée à ' . $tache->getAssignee()->getNom() : '';
        $log->setDetails('Tâche "' . $tache->getTitre() . '" créée dans "' . $statut->getTitre() . '"' . $assigneeNom);
        $em->persist($log);

        $em->flush();

        return $this->json([
            'message'    => 'Tâche créée avec succès',
            'id'         => $tache->getId(),
            'titre'      => $tache->getTitre(),
            'position'   => $tache->getPosition(),
            'statut_id'  => $tache->getStatut()->getId(),
            'label'      => $tache->getLabel(),
            'date_limite'=> $tache->getDateLimite() ? $tache->getDateLimite()->format('Y-m-d H:i:s') : null,
            'note_avancement'=> $tache->getNoteAvancement(),
            'sous_taches'=> $tache->getSousTaches(),
            'priorite'   => $tache->getPriorite(),
            'assignee'   => $tache->getAssignee() ? [
                'id'  => $tache->getAssignee()->getId(),
                'nom' => $tache->getAssignee()->getNom(),
            ] : null,
        ], Response::HTTP_CREATED);
    }

    /**
     * GET /api/taches/{id}
     * Retourne le détail d'une tâche.
     */
    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(Tache $tache): JsonResponse
    {
        return $this->json([
            'id'            => $tache->getId(),
            'titre'         => $tache->getTitre(),
            'description'   => $tache->getDescription(),
            'position'      => $tache->getPosition(),
            'statut_id'     => $tache->getStatut()->getId(),
            'label'         => $tache->getLabel(),
            'date_limite'   => $tache->getDateLimite() ? $tache->getDateLimite()->format('Y-m-d H:i:s') : null,
            'note_avancement'=> $tache->getNoteAvancement(),
            'sous_taches'   => $tache->getSousTaches(),
            'priorite'      => $tache->getPriorite(),
            'date_creation' => $tache->getDateCreation()->format('Y-m-d H:i:s'),
            'assignee'      => $tache->getAssignee() ? [
                'id'  => $tache->getAssignee()->getId(),
                'nom' => $tache->getAssignee()->getNom(),
            ] : null,
        ]);
    }

    /**
     * ⚡ PUT /api/taches/{id} — ENDPOINT CRITIQUE : DRAG & DROP + modification + assignation
     *
     * Appelé par Vue.js de manière silencieuse (sans rechargement de page)
     * lorsque l'utilisateur dépose une carte ou la modifie.
     *
     * Body JSON attendu (tous les champs sont optionnels individuellement) :
     * {
     *   "statut_id": 3,        ← nouvelle colonne (si déplacement horizontal)
     *   "position": 1,         ← nouvelle position dans la colonne
     *   "titre": "...",        ← (optionnel) si on modifie aussi le titre
     *   "description": "...",  ← (optionnel)
     *   "assignee_id": 2       ← (optionnel, null pour désassigner)
     * }
     */
    #[Route('/{id}', name: 'update', methods: ['PUT'])]
    public function update(
        Tache $tache,
        Request $request,
        EntityManagerInterface $em,
        StatutRepository $statutRepo,
        UtilisateurRepository $utilisateurRepo
    ): JsonResponse {
        $user = $this->getUser();
        $isAdmin = $this->isGranted('ROLE_ADMIN');
        $isAssignee = $user && $tache->getAssignee() && $tache->getAssignee()->getId() === $user->getId();

        // Un membre normal ne peut modifier QUE le statut et la position de sa propre tâche
        if (!$isAdmin && !$isAssignee) {
            return $this->json(['error' => 'Non autorisé. Vous ne pouvez modifier que les tâches qui vous sont assignées.'], Response::HTTP_FORBIDDEN);
        }

        $data = json_decode($request->getContent(), true);

        // Si l'utilisateur n'est pas admin, il ne peut modifier que statut_id, position et note_avancement
        if (!$isAdmin) {
            $allowedKeys = ['statut_id', 'position', 'note_avancement'];
            foreach ($data as $key => $value) {
                if (!in_array($key, $allowedKeys)) {
                    return $this->json(['error' => 'Non autorisé. Un membre ne peut modifier que l\'état d\'avancement (colonne/position/note).'], Response::HTTP_FORBIDDEN);
                }
            }
        }

        // Mise à jour du statut (colonne) — Déplacement horizontal (Drag & Drop)
        if (isset($data['statut_id'])) {
            $newStatut = $statutRepo->find($data['statut_id']);
            if (!$newStatut) {
                return $this->json(['error' => 'Statut cible introuvable.'], Response::HTTP_NOT_FOUND);
            }
            $tache->setStatut($newStatut);
        }

        // Mise à jour de la position — Réordonnancement vertical
        if (isset($data['position'])) {
            $tache->setPosition((int)$data['position']);
        }

        // Mise à jour du titre
        if (!empty($data['titre'])) {
            $tache->setTitre($data['titre']);
        }

        // Mise à jour de la description
        if (array_key_exists('description', $data)) {
            $tache->setDescription($data['description']);
        }

        if (array_key_exists('label', $data)) {
            $tache->setLabel($data['label']);
        }

        if (array_key_exists('date_limite', $data)) {
            try {
                $tache->setDateLimite($data['date_limite'] ? new \DateTime($data['date_limite']) : null);
            } catch (\Exception $e) {}
        }

        if (array_key_exists('note_avancement', $data)) {
            $tache->setNoteAvancement($data['note_avancement']);
        }

        if (array_key_exists('sous_taches', $data)) {
            $tache->setSousTaches($data['sous_taches']);
        }

        if (array_key_exists('priorite', $data)) {
            $tache->setPriorite($data['priorite']);
        }

        // Mise à jour de l'assigné
        if (array_key_exists('assignee_id', $data)) {
            if ($data['assignee_id'] === null || $data['assignee_id'] === 0) {
                // Désassigner
                $tache->setAssignee(null);
            } else {
                $assignee = $utilisateurRepo->find($data['assignee_id']);
                if ($assignee) {
                    $tache->setAssignee($assignee);
                }
            }
        }

        // ── Journal d'activité : Déplacement / Assignation / Avancement
        $project = $tache->getStatut()->getProject();
        $logsToCreate = [];

        if (isset($data['statut_id'])) {
            // On a déjà changé le statut — on récupère l'ancien depuis la DB n'est plus possible
            // On logge simplement le déplacement avec le nouveau statut
            $logsToCreate[] = [
                'action'  => 'Déplacement',
                'details' => 'Tâche "' . $tache->getTitre() . '" déplacée vers "' . $tache->getStatut()->getTitre() . '"',
            ];
        }

        if (array_key_exists('assignee_id', $data) && $data['assignee_id'] !== null) {
            $nomAssignee = $tache->getAssignee() ? $tache->getAssignee()->getNom() : 'Inconnu';
            $logsToCreate[] = [
                'action'  => 'Assignation',
                'details' => 'Tâche "' . $tache->getTitre() . '" assignée à ' . $nomAssignee,
            ];
        } elseif (array_key_exists('assignee_id', $data) && $data['assignee_id'] === null) {
            $logsToCreate[] = [
                'action'  => 'Désassignation',
                'details' => 'Tâche "' . $tache->getTitre() . '" désassignée',
            ];
        }

        if (array_key_exists('note_avancement', $data) && !isset($data['statut_id']) && !array_key_exists('assignee_id', $data)) {
            $auteurNom = $this->getUser() ? $this->getUser()->getNom() : 'Inconnu';
            $logsToCreate[] = [
                'action'  => 'Avancement',
                'details' => $auteurNom . ' a mis à jour l\'avancement de "' . $tache->getTitre() . '"',
            ];
        }

        foreach ($logsToCreate as $logData) {
            $log = new ActivityLog();
            $log->setProject($project);
            $log->setUtilisateur($this->getUser());
            $log->setAction($logData['action']);
            $log->setDetails($logData['details']);
            $em->persist($log);
        }

        $em->flush();

        return $this->json([
            'message'    => 'Tâche mise à jour avec succès',
            'statut_id'  => $tache->getStatut()->getId(),
            'position'   => $tache->getPosition(),
            'note_avancement'=> $tache->getNoteAvancement(),
            'assignee'   => $tache->getAssignee() ? [
                'id'  => $tache->getAssignee()->getId(),
                'nom' => $tache->getAssignee()->getNom(),
            ] : null,
        ], Response::HTTP_OK);
    }

    /**
     * DELETE /api/taches/{id}
     * Supprime une tâche.
     */
    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Tache $tache, EntityManagerInterface $em): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN', null, 'Seul un administrateur peut supprimer des tâches.');
        
        $em->remove($tache);
        $em->flush();

        return $this->json(['message' => 'Tâche supprimée avec succès']);
    }
}
