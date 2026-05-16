<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\TacheRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * AuthController — Gère l'inscription et la connexion des utilisateurs.
 *
 * Routes :
 *   POST /api/register       → Créer un compte (ROLE_USER uniquement)
 *   POST /api/login_check    → Connexion (gérée par LexikJWT via security.yaml)
 *   GET  /api/me             → Profil de l'utilisateur connecté
 *   GET  /api/utilisateurs   → Liste tous les membres (ROLE_ADMIN uniquement)
 *
 * La route /api/login_check est automatiquement créée par LexikJWT.
 */
#[Route('/api', name: 'api_auth_')]
class AuthController extends AbstractController
{
    /**
     * Inscription d'un nouvel utilisateur.
     * SEUL le rôle ROLE_USER peut être créé via cette route.
     * L'admin est créé via la commande : php bin/console app:create-admin
     *
     * Requête attendue (JSON) :
     * {
     *   "nom": "Alice Dupont",
     *   "email": "alice@example.com",
     *   "mot_de_passe": "password123"
     * }
     *
     * Réponse succès (201 Created) :
     * { "message": "Utilisateur créé avec succès", "id": 1 }
     */
    #[Route('/register', name: 'register', methods: ['POST'])]
    public function register(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $em,
        UtilisateurRepository $utilisateurRepo
    ): JsonResponse {
        // Décoder le corps JSON de la requête
        $data = json_decode($request->getContent(), true);

        // Validation des champs obligatoires
        if (empty($data['nom']) || empty($data['email']) || empty($data['mot_de_passe'])) {
            return $this->json(
                ['error' => 'Les champs nom, email et mot_de_passe sont obligatoires.'],
                Response::HTTP_BAD_REQUEST
            );
        }

        // 🔒 Bloquer toute tentative de créer un admin via l'API publique
        if (isset($data['role']) && $data['role'] === 'ROLE_ADMIN') {
            return $this->json(
                ['error' => 'La création d\'un administrateur via l\'API est interdite.'],
                Response::HTTP_FORBIDDEN
            );
        }

        // Vérifier si l'email est déjà utilisé
        if ($utilisateurRepo->findByEmail($data['email'])) {
            return $this->json(
                ['error' => 'Cet email est déjà utilisé.'],
                Response::HTTP_CONFLICT
            );
        }

        // Créer l'entité Utilisateur avec le rôle ROLE_USER uniquement
        try {
            $utilisateur = new Utilisateur();
            $utilisateur->setNom($data['nom']);
            $utilisateur->setEmail($data['email']);
            $utilisateur->setRoles(['ROLE_USER']);

            // Hacher le mot de passe avec l'algorithme configuré dans security.yaml (bcrypt)
            $hashedPassword = $passwordHasher->hashPassword($utilisateur, $data['mot_de_passe']);
            $utilisateur->setMotDePasse($hashedPassword);

            // Persister en base de données
            $em->persist($utilisateur);
            $em->flush();
        } catch (\Exception $e) {
            return $this->json([
                'error' => 'Erreur serveur: ' . $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->json(
            ['message' => 'Utilisateur créé avec succès', 'id' => $utilisateur->getId()],
            Response::HTTP_CREATED
        );
    }

    /**
     * Retourne les informations de l'utilisateur connecté.
     * Protégé par JWT (voir security.yaml).
     *
     * Route : GET /api/me
     * Header requis : Authorization: Bearer {token}
     */
    #[Route('/me', name: 'me', methods: ['GET'])]
    public function me(): JsonResponse
    {
        /** @var Utilisateur $user */
        $user = $this->getUser();

        if (!$user) {
            return $this->json(['error' => 'Non authentifié'], Response::HTTP_UNAUTHORIZED);
        }

        return $this->json([
            'id'    => $user->getId(),
            'nom'   => $user->getNom(),
            'email' => $user->getEmail(),
            'roles' => $user->getRoles(),
        ]);
    }

    /**
     * Retourne la liste de tous les membres inscrits.
     * ⚠️ Réservé à l'admin (voir security.yaml access_control).
     *
     * Route : GET /api/utilisateurs
     * Header requis : Authorization: Bearer {token_admin}
     *
     * Réponse : [ { "id": 1, "nom": "Alice", "email": "alice@...", "roles": [...] }, ... ]
     */
    #[Route('/utilisateurs', name: 'list_utilisateurs', methods: ['GET'])]
    public function listUtilisateurs(UtilisateurRepository $utilisateurRepo): JsonResponse
    {
        // Vérifier que l'utilisateur connecté est bien admin
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $utilisateurs = $utilisateurRepo->findAllMembers();

        $data = array_map(fn(Utilisateur $u) => [
            'id'    => $u->getId(),
            'nom'   => $u->getNom(),
            'email' => $u->getEmail(),
            'roles' => $u->getRoles(),
        ], $utilisateurs);

        return $this->json($data);
    }

    /**
     * POST /api/utilisateurs
     * Crée un nouveau membre (admin uniquement).
     */
    #[Route('/utilisateurs', name: 'create_utilisateur', methods: ['POST'])]
    public function createUtilisateur(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $em,
        UtilisateurRepository $utilisateurRepo
    ): JsonResponse {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $data = json_decode($request->getContent(), true);

        if (empty($data['nom']) || empty($data['email']) || empty($data['mot_de_passe'])) {
            return $this->json(
                ['error' => 'Les champs nom, email et mot_de_passe sont obligatoires.'],
                Response::HTTP_BAD_REQUEST
            );
        }

        if ($utilisateurRepo->findByEmail($data['email'])) {
            return $this->json(
                ['error' => 'Cet email est déjà utilisé.'],
                Response::HTTP_CONFLICT
            );
        }

        $utilisateur = new Utilisateur();
        $utilisateur->setNom($data['nom']);
        $utilisateur->setEmail($data['email']);
        $utilisateur->setRoles(['ROLE_USER']);
        $utilisateur->setMotDePasse($passwordHasher->hashPassword($utilisateur, $data['mot_de_passe']));

        $em->persist($utilisateur);
        $em->flush();

        return $this->json([
            'id'    => $utilisateur->getId(),
            'nom'   => $utilisateur->getNom(),
            'email' => $utilisateur->getEmail(),
            'roles' => $utilisateur->getRoles(),
        ], Response::HTTP_CREATED);
    }

    /**
     * PUT /api/utilisateurs/{id}
     * Modifie un membre (admin uniquement).
     * Le mot de passe n'est changé que si fourni et non vide.
     */
    #[Route('/utilisateurs/{id}', name: 'update_utilisateur', methods: ['PUT'])]
    public function updateUtilisateur(
        Utilisateur $utilisateur,
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $em,
        UtilisateurRepository $utilisateurRepo
    ): JsonResponse {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (in_array('ROLE_ADMIN', $utilisateur->getRoles())) {
            return $this->json(
                ['error' => 'Impossible de modifier un administrateur.'],
                Response::HTTP_FORBIDDEN
            );
        }

        $data = json_decode($request->getContent(), true);

        if (!empty($data['nom'])) {
            $utilisateur->setNom($data['nom']);
        }

        if (!empty($data['email']) && $data['email'] !== $utilisateur->getEmail()) {
            $existing = $utilisateurRepo->findByEmail($data['email']);
            if ($existing && $existing->getId() !== $utilisateur->getId()) {
                return $this->json(['error' => 'Cet email est déjà utilisé.'], Response::HTTP_CONFLICT);
            }
            $utilisateur->setEmail($data['email']);
        }

        if (!empty($data['mot_de_passe'])) {
            $utilisateur->setMotDePasse($passwordHasher->hashPassword($utilisateur, $data['mot_de_passe']));
        }

        $em->flush();

        return $this->json([
            'id'    => $utilisateur->getId(),
            'nom'   => $utilisateur->getNom(),
            'email' => $utilisateur->getEmail(),
            'roles' => $utilisateur->getRoles(),
        ]);
    }

    /**
     * DELETE /api/utilisateurs/{id}
     * Supprime un membre (non-admin uniquement).
     * Réservé à l'admin.
     */
    #[Route('/utilisateurs/{id}', name: 'delete_utilisateur', methods: ['DELETE'])]
    public function deleteUtilisateur(
        Utilisateur $utilisateur,
        EntityManagerInterface $em
    ): JsonResponse {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (in_array('ROLE_ADMIN', $utilisateur->getRoles())) {
            return $this->json(
                ['error' => 'Impossible de supprimer un administrateur.'],
                Response::HTTP_FORBIDDEN
            );
        }

        $em->remove($utilisateur);
        $em->flush();

        return $this->json(['message' => 'Membre supprimé avec succès.']);
    }
}
