<?php

namespace App\Entity;

use App\Repository\TacheRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Entité Tache — Représente une "Carte" dans le tableau Kanban.
 *
 * POINT CRITIQUE — DRAG & DROP :
 * Quand l'utilisateur déplace une carte vers une autre colonne,
 * Vue.js envoie un PUT /api/taches/{id} avec le nouveau statut_id et position.
 * Symfony met à jour UNIQUEMENT ces deux champs et renvoie 200 OK.
 */
#[ORM\Entity(repositoryClass: TacheRepository::class)]
#[ORM\Table(name: 'tache')]
class Tache
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    /** Titre de la carte affiché dans la colonne */
    #[ORM\Column(type: 'string', length: 255)]
    private string $titre;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /** Date de création, initialisée automatiquement */
    #[ORM\Column(type: 'datetime')]
    private \DateTimeInterface $date_creation;

    /**
     * Position verticale dans la colonne (0 = en haut).
     * Mis à jour lors du Drag & Drop pour maintenir l'ordre.
     */
    #[ORM\Column(type: 'integer')]
    private int $position = 0;

    /**
     * Relation ManyToOne : Plusieurs tâches → Un statut (colonne).
     * FK : statut_id dans la table SQL Server.
     *
     * ⚡ C'est CE champ qui change lors du Drag & Drop !
     * Quand l'utilisateur dépose la carte dans une autre colonne,
     * on change le statut_id via PUT /api/taches/{id}.
     */
    #[ORM\ManyToOne(targetEntity: Statut::class, inversedBy: 'taches')]
    #[ORM\JoinColumn(name: 'statut_id', referencedColumnName: 'id', nullable: false)]
    private Statut $statut;

    #[ORM\ManyToOne(targetEntity: Utilisateur::class)]
    #[ORM\JoinColumn(name: 'assignee_id', referencedColumnName: 'id', nullable: true)]
    private ?Utilisateur $assignee = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $label = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $date_limite = null;

    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $sous_taches = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $note_avancement = null;

    #[ORM\Column(type: 'string', length: 10, nullable: true)]
    private ?string $priorite = null;

    public function __construct()
    {
        $this->date_creation = new \DateTime(); // Timestamp automatique à la création
        $this->sous_taches = [];
    }

    // ================================================================
    // Getters & Setters
    // ================================================================

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): self
    {
        $this->titre = $titre;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;
        return $this;
    }

    public function getDateCreation(): \DateTimeInterface
    {
        return $this->date_creation;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): self
    {
        $this->position = $position;
        return $this;
    }

    public function getStatut(): Statut
    {
        return $this->statut;
    }

    public function setStatut(Statut $statut): self
    {
        $this->statut = $statut;
        return $this;
    }

    public function getAssignee(): ?Utilisateur
    {
        return $this->assignee;
    }

    public function setAssignee(?Utilisateur $assignee): self
    {
        $this->assignee = $assignee;
        return $this;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(?string $label): self
    {
        $this->label = $label;
        return $this;
    }

    public function getDateLimite(): ?\DateTimeInterface
    {
        return $this->date_limite;
    }

    public function setDateLimite(?\DateTimeInterface $date_limite): self
    {
        $this->date_limite = $date_limite;
        return $this;
    }

    public function getSousTaches(): ?array
    {
        return $this->sous_taches;
    }

    public function setSousTaches(?array $sous_taches): self
    {
        $this->sous_taches = $sous_taches;
        return $this;
    }

    public function getNoteAvancement(): ?string
    {
        return $this->note_avancement;
    }

    public function setNoteAvancement(?string $note_avancement): self
    {
        $this->note_avancement = $note_avancement;
        return $this;
    }

    public function getPriorite(): ?string
    {
        return $this->priorite;
    }

    public function setPriorite(?string $priorite): self
    {
        $this->priorite = $priorite;
        return $this;
    }
}
