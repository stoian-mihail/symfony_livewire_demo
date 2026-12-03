<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** The pages only render a template; the behaviour lives in the live components they include. */
class BdeController extends AbstractController
{
    #[Route('/bde', name: 'bde_list')]
    public function list(): Response
    {
        return $this->render('bde/list_page.html.twig');
    }

    #[Route('/bde/details/{id}', name: 'bde_details', requirements: ['id' => '\d+'], defaults: ['id' => null])]
    public function details(?int $id): Response
    {
        return $this->render('bde/details_page.html.twig', ['id' => $id]);
    }
}
