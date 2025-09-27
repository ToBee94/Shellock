<?php

namespace Shellock\Controller;

use Shellock\Entity\User;
use Shellock\Entity\Server;
use Shellock\Form\UserRegistrationType;
use Shellock\Service\UserRegistrationService;
use Shellock\Service\DashboardService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class WebController extends AbstractController
{
    public function __construct(
        private UserRegistrationService $userRegistrationService,
        private EntityManagerInterface $entityManager,
        private DashboardService $dashboardService
    ) {}

    #[Route('/login', name: 'login')]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('dashboard');
        }

        $error = $authenticationUtils->getLastAuthenticationError();
        $lastUsername = $authenticationUtils->getLastUsername();

        return $this->render('auth/login.html.twig', [
            'last_username' => $lastUsername,
            'error' => $error,
        ]);
    }

    #[Route('/logout', name: 'logout')]
    public function logout(): void
    {
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }

    #[Route('/register', name: 'register')]
    public function register(Request $request): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('dashboard');
        }

        $form = $this->createForm(UserRegistrationType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $data = $form->getData();
                $response = $this->userRegistrationService->registerUser($data);

                $this->addFlash('success', 'Registration successful! You can now log in.');
                return $this->redirectToRoute('login');
            } catch (\DomainException $e) {
                $this->addFlash('error', $e->getMessage());
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->render('auth/register.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/', name: 'dashboard')]
    public function dashboard(): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('login');
        }

        // Get statistics for dashboard
        $stats = $this->dashboardService->getStatistics($user);

        return $this->render('dashboard/index.html.twig', [
            'user' => $user,
            'stats' => $stats,
        ]);
    }

    #[Route('/register/{registrationCode}', name: 'server_register')]
    public function registerServer(string $registrationCode): Response
    {
        $server = $this->entityManager->getRepository(Server::class)
            ->findOneBy(['registrationCode' => $registrationCode]);

        if (!$server) {
            throw $this->createNotFoundException('Invalid registration code');
        }

        if ($server->isRegistered()) {
            return $this->render('servers/already_registered.html.twig', [
                'server' => $server
            ]);
        }

        return $this->render('servers/register.html.twig', [
            'server' => $server,
            'registrationCode' => $registrationCode
        ]);
    }

}
