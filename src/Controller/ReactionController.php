<?php

namespace App\Controller;

use App\Entity\Message;
use App\Entity\Reaction;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/reaction')]
final class ReactionController extends AbstractController
{
    #[Route('/toggle/{message}/{emoji}', name: 'app_reaction_toggle' )]
    public function toggle(
        Message $message,
        string $emoji,
        EntityManagerInterface $em
    ): Response {
        $user = $this->getUser();
    
        if (!$user) {
            return $this->json(['error' => 'Unauthorized'], 403);
        }
    
        $existing = null;
    
        foreach ($message->getReactions() as $reaction) {
            if (
                $reaction->getUser()?->getId() === $user->getId() &&
                $reaction->getEmoji() === $emoji
            ) {
                $existing = $reaction;
                break;
            }
        }
    
        if ($existing) {
            $em->remove($existing);
        } else {
            $reaction = new Reaction();
            $reaction->setUser($user);
            $reaction->setMessage($message);
            $reaction->setEmoji($emoji);
            $em->persist($reaction);
        }
    
        $em->flush();
    
        // 🔥 RETURN UPDATED REACTIONS
        $data = [];
    
        foreach ($message->getReactions() as $r) {
            $data[] = [
                'emoji' => $r->getEmoji(),
                'user' => $r->getUser()->getNom()
            ];
        }
    
        return $this->json([
            'success' => true,
            'reactions' => $data
        ]);
    }
}