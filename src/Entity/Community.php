<?php

namespace App\Entity;

use App\Repository\CommunityRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CommunityRepository::class)]
class Community
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\ManyToOne(inversedBy: 'communities')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $createdBy = null;

    /**
     * @var Collection<int, CommunityMember>
     */
    #[ORM\OneToMany(targetEntity: CommunityMember::class, mappedBy: 'community')]
    private Collection $communityMembers;

    /**
     * @var Collection<int, Message>
     */
    #[ORM\OneToMany(targetEntity: Message::class, mappedBy: 'community' ,cascade: ['remove'])]
    private Collection $messages;

    public function __construct()
    {
        $this->communityMembers = new ArrayCollection();
        $this->messages = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?User $createdBy): static
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    /**
     * @return Collection<int, CommunityMember>
     */
    public function getCommunityMembers(): Collection
    {
        return $this->communityMembers;
    }

    public function addCommunityMember(CommunityMember $communityMember): static
    {
        if (!$this->communityMembers->contains($communityMember)) {
            $this->communityMembers->add($communityMember);
            $communityMember->setCommunity($this);
        }

        return $this;
    }

    public function removeCommunityMember(CommunityMember $communityMember): static
    {
        if ($this->communityMembers->removeElement($communityMember)) {
            // set the owning side to null (unless already changed)
            if ($communityMember->getCommunity() === $this) {
                $communityMember->setCommunity(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Message>
     */
    public function getMessages(): Collection
    {
        return $this->messages;
    }

    public function addMessage(Message $message): static
    {
        if (!$this->messages->contains($message)) {
            $this->messages->add($message);
            $message->setCommunity($this);
        }

        return $this;
    }

    public function removeMessage(Message $message): static
    {
        if ($this->messages->removeElement($message)) {
            // set the owning side to null (unless already changed)
            if ($message->getCommunity() === $this) {
                $message->setCommunity(null);
            }
        }

        return $this;
    }
}
