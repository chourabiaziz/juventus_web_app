<?php

namespace App\Controller;

use App\Entity\Community;
use App\Entity\Conversation;
use App\Entity\Message;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/message')]
final class MessageController extends AbstractController
{

    #[Route('/community/{id}/latest', name: 'app_message_latest')]
    public function latest(Request $request, Community $community, EntityManagerInterface $em)
    {
        $lastId = (int) $request->query->get('id', 0);
    
        $messages = $em->getRepository(Message::class)
            ->createQueryBuilder('m')
            ->where('m.community = :community')
            ->andWhere('m.id > :lastId')
            ->setParameter('community', $community)
            ->setParameter('lastId', $lastId)
            ->orderBy('m.id', 'ASC')
            ->getQuery()
            ->getResult();
    
        $data = [];
    
        foreach ($messages as $m) {
            $data[] = [
                'id' => $m->getId(),
                'content' => $m->getContent(),
                'user' => $m->getSender()->getNom(),
                'mine' => $m->getSender()->getId() === $this->getUser()?->getId(),
                'time' => $m->getCreatedAt()->format('H:i')
            ];
        }
    
        return $this->json($data);
    }

    #[Route('/community/{id}/send', name: 'app_message_send_community', methods: ['POST'])]
    public function sendToCommunity(Request $request, Community $community, EntityManagerInterface $em): Response
    {
        $currentUser = $this->getUser();
    
        if (!$currentUser) {
            return $this->json(['error' => 'Unauthorized'], 403);
        }
    
        $content = trim((string) $request->request->get('content'));
        $uploadedFile = $request->files->get('file');
    
        if ($content === '' && !$uploadedFile) {
            return $this->json(['error' => 'Empty message'], 400);
        }
    
        $message = new Message();
        $message->setSender($currentUser);
        $message->setCommunity($community);
        $message->setCreatedAt(new \DateTime());
    
        if ($uploadedFile) {
            $mime = $uploadedFile->getMimeType();
            $newFilename = uniqid() . '.' . $uploadedFile->guessExtension();
    
            $uploadedFile->move(
                $this->getParameter('message_directory'),
                $newFilename
            );
    
            if (str_starts_with($mime, 'image/')) {
                $type = 'image';
            } elseif (str_starts_with($mime, 'audio/')) {
                $type = 'audio';
            } else {
                $type = 'file';
            }
    
            $message->setType($type);
            $message->setFile($newFilename);
            $message->setContent($content ?: '[file]');
        } else {
            $message->setType('text');
            $message->setContent($content);
        }
    
        $em->persist($message);
        $em->flush();
    
        return $this->json([
            'id' => $message->getId(),
            'content' => $message->getContent(),
            'type' => $message->getType(),
            'file' => $message->getFile(),
            'user' => $currentUser->getNom(). " " .$currentUser->getPrenom() .' ' . "(vous)",
            'time' => $message->getCreatedAt()->format('H:i'),
            'mine' => true // 🔥 OBLIGATOIRE
            
        ]);
    }



    #[Route('/conversation/{id}/send', name: 'app_message_send_conversation', methods: ['POST'])]
    public function sendToConversation(
        Request $request,
        Conversation $conversation,
        EntityManagerInterface $em
    ): Response {
        /** @var User $currentUser */
        $currentUser = $this->getUser();

        if (!$currentUser) {
            throw $this->createAccessDeniedException('Veuillez vous connecter.');
        }

        $allowed = false;
        foreach ($conversation->getParticipants() as $participant) {
            if ($participant->getId() === $currentUser->getId()) {
                $allowed = true;
                break;
            }
        }

        if (!$allowed) {
            throw $this->createAccessDeniedException('Accès refusé.');
        }

        $content = trim((string) $request->request->get('content'));
        $uploadedFile = $request->files->get('file');

        if ($content === '' && !$uploadedFile) {
            $this->addFlash('warning', 'Le message est vide.');
            return $this->redirectToRoute('app_conversation_show', ['id' => $conversation->getId()]);
        }

        $message = new Message();
        $message->setSender($currentUser);
        $message->setConversation($conversation);
        $message->setCreatedAt(new \DateTime());

        if ($uploadedFile) {
            $newFilename = uniqid() . '.' . $uploadedFile->guessExtension();

            try {
                $uploadedFile->move(
                    $this->getParameter('message_directory'),
                    $newFilename
                );
            } catch (FileException $e) {
                $this->addFlash('danger', 'Erreur upload fichier.');
                return $this->redirectToRoute('app_conversation_show', ['id' => $conversation->getId()]);
            }

            $mime = $uploadedFile->getMimeType();

            if (str_starts_with((string) $mime, 'image/')) {
                $message->setType('image');
            } elseif (str_starts_with((string) $mime, 'audio/')) {
                $message->setType('audio');
            } else {
                $message->setType('file');
            }

            $message->setFile($newFilename);

            if ($content !== '') {
                $message->setContent($content);
            }
        } else {
            $message->setType('text');
            $message->setContent($content);
        }

        $em->persist($message);
        $em->flush();

        return $this->redirectToRoute('app_conversation_show', ['id' => $conversation->getId()]);
    }

    #[Route('/{id}/delete', name: 'app_message_delete', methods: ['POST'])]
    public function delete(Message $message, EntityManagerInterface $em): Response
    {
        /** @var User $currentUser */
        $currentUser = $this->getUser();

        if (!$currentUser) {
            throw $this->createAccessDeniedException('Veuillez vous connecter.');
        }

        if ($message->getSender()?->getId() !== $currentUser->getId() && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException('Vous ne pouvez pas supprimer ce message.');
        }

        $communityId = $message->getCommunity()?->getId();
        $conversationId = $message->getConversation()?->getId();

        $em->remove($message);
        $em->flush();

        $this->addFlash('success', 'Message supprimé.');

        if ($communityId) {
            return $this->redirectToRoute('app_community_show', ['id' => $communityId]);
        }

        if ($conversationId) {
            return $this->redirectToRoute('app_conversation_show', ['id' => $conversationId]);
        }

        return $this->redirectToRoute('app_community_index');
    }
}