<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** The page only renders a template; the behaviour lives in the live components it includes. */
class DemoController extends AbstractController
{
    #[Route('/demo', name: 'demo_control_room')]
    public function controlRoom(): Response
    {
        return $this->render('demo/control_room_page.html.twig');
    }
}
