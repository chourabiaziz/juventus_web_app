<?php

namespace App\Controller;

use App\Entity\Community;
use App\Entity\CommunityMember;
use App\Entity\User;
use App\Repository\CommunityRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/community')]
final class CommunityController extends AbstractController
{
    #[Route('/', name: 'app_community_index', methods: ['GET'])]
    public function index(CommunityRepository $communityRepository): Response
    {
        $communities = $communityRepository->findBy([], ['id' => 'DESC']);

        return $this->render('community/index.html.twig', [
            'communities' => $communities,
        ]);
    }

    #[Route('/new', name: 'app_community_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if ($request->isMethod('POST')) {
            $name = trim((string) $request->request->get('name'));

            if ($name === '') {
                $this->addFlash('danger', 'Le nom de la communauté est obligatoire.');
                return $this->redirectToRoute('app_community_new');
            }

            $community = new Community();
            $community->setName($name);
            $community->setCreatedBy($this->getUser());

            $em->persist($community);

            $member = new CommunityMember();
            $member->setUser($this->getUser());
            $member->setCommunity($community);

            $em->persist($member);
            $em->flush();

            $this->addFlash('success', 'Communauté créée avec succès.');
            return $this->redirectToRoute('app_community_show', ['id' => $community->getId()]);
        }

        return $this->render('community/new.html.twig');
    }
    #[Route('/{id}/search-users', name: 'app_user_search')]
        public function searchUsers(
        Request $request,
        UserRepository $repo,
        Community $community // 🔥 IMPORTANT
    ): Response {
    
        $q = $request->query->get('q', '');
        $currentUser = $this->getUser();
    
        // 🔥 récupérer IDs membres déjà dans communauté
        $memberIds = [];
        foreach ($community->getCommunityMembers() as $member) {
            $memberIds[] = $member->getUser()->getId();
        }
    
        $qb = $repo->createQueryBuilder('u');
    
        // 🔥 EXCLUDE current user
        if ($currentUser) {
            $qb->andWhere('u.id != :me')
               ->setParameter('me', $currentUser->getId());
        }
    
        // 🔥 EXCLUDE members
        if (!empty($memberIds)) {
            $qb->andWhere('u.id NOT IN (:members)')
               ->setParameter('members', $memberIds);
        }
    
        // 🔍 SEARCH or DEFAULT
        if ($q) {
            $qb->andWhere('LOWER(u.nom) LIKE :q OR LOWER(u.prenom) LIKE :q')
               ->setParameter('q', '%'.strtolower($q).'%');
        }
    
        // 🔥 LAST USERS (default)
        $qb->orderBy('u.id', 'DESC')
           ->setMaxResults(30);
    
        $users = $qb->getQuery()->getResult();
    
        $data = [];
    
        foreach ($users as $u) {
            $data[] = [
                'id' => $u->getId(),
                'name' => $u->getNom().' '.$u->getPrenom()
            ];
        }
    
        return $this->json($data);
    }
    #[Route('/{id}', name: 'app_community_show', methods: ['GET'])]
    public function show(Community $community, UserRepository $userRepository): Response
    {
        $this->denyIfNotMember($community);

        $allUsers = $userRepository->findBy([], ['nom' => 'ASC']);

        return $this->render('community/show.html.twig', [
            'community' => $community,
            'allUsers' => $allUsers,
        ]);
    }
    #[Route('/{id}/settings', name: 'app_community_settings')]
public function settings(Community $community): Response
{
    return $this->render('community/settings.html.twig', [
        'community' => $community
    ]);
}

#[Route('/{id}/add-member', name: 'app_community_add_member', methods: ['POST'])]
public function addMember(
    Request $request,
    Community $community,
    UserRepository $userRepository,
    EntityManagerInterface $em
): Response {

    $this->denyAccessUnlessGranted('ROLE_ADMIN');

    // 🔥 ICI (AJAX JSON)
    $data = json_decode($request->getContent(), true);
    $userIds = $data['users'] ?? [];

    if (!$userIds) {
        return $this->json(['error' => 'Aucun utilisateur sélectionné'], 400);
    }

    foreach ($userIds as $userId) {

        $user = $userRepository->find($userId);
        if (!$user) continue;

        $exists = false;

        foreach ($community->getCommunityMembers() as $member) {
            if ($member->getUser()?->getId() === $user->getId()) {
                $exists = true;
                break;
            }
        }

        if (!$exists) {
            $member = new CommunityMember();
            $member->setUser($user);
            $member->setCommunity($community);
            $em->persist($member);
        }
    }

    $em->flush();

    return $this->json(['success' => true]);
}

    #[Route('/{id}/remove-member/{userId}', name: 'app_community_remove_member', methods: ['POST'])]
    public function removeMember(
        Community $community,
        int $userId,
        EntityManagerInterface $em
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        foreach ($community->getCommunityMembers() as $member) {
            if ($member->getUser()?->getId() === $userId) {
                $em->remove($member);
                $em->flush();

                $this->addFlash('success', 'Utilisateur retiré de la communauté.');
                return $this->redirectToRoute('app_community_show', ['id' => $community->getId()]);
            }
        }

        $this->addFlash('warning', 'Membre introuvable.');
        return $this->redirectToRoute('app_community_show', ['id' => $community->getId()]);
    }

    private function denyIfNotMember(Community $community): void
    {
        $user = $this->getUser();

        if (!$user) {
            throw $this->createAccessDeniedException('Veuillez vous connecter.');
        }

        if ($this->isGranted('ROLE_ADMIN')) {
            return;
        }

        foreach ($community->getCommunityMembers() as $member) {
            if ($member->getUser()?->getId() === $user->getId()) {
                return;
            }
        }

        throw $this->createAccessDeniedException('Vous n’êtes pas membre de cette communauté.');
    }






}