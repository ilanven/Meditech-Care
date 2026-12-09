<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Employe\CreateEmployeInput;
use App\Dto\Employe\EmployeOutput;
use App\Entity\Employe;
use App\Repository\EmployeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Nelmio\ApiDocBundle\Attribute\Model;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use OpenApi\Attributes as OA;
use OpenApi\Attributes\JsonContent;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerExceptionInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Component\Validator\Validator\VlidatorInterface;

#[Route('/api/employe', name: 'api_employe', format: 'json')]
final class EmployeController extends AbstractController
{
    #[Route('', name: 'index', methods: ['GET'])]
    #[OA\Get(
        summary: 'Lister tous les employés',
        description: 'Retourner tous les employés, triés par nom croissant.',
        tags: ['Employes'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Tableau contenant les détails de chaque employé, éventuellement vide (si aucun employé d\'enregistré).',
                content: new OA\JsonContent(
                    type: 'object',
                    properties: [
                        new OA\Property(
                            property: 'success',
                            type: 'boolean',
                            example: true,
                        ),
                        new OA\Property(
                            property: 'data',
                            type: 'array',
                            items: new OA\Items(
                                ref: new Model(type: EmployeOutput::class),
                            ),
                        ),
                    ],
                ),
            ),
        ],
    )]
    public function index(EmployeRepository $employerRepository): JsonResponse
    {
        $employes = $employerRepository->findBy([], ['nom' => 'ASC']);
        return $this->json(['success' => true, 'data' => array_map(EmployeOutput::fromEntity(...), $employes)]);
    }


    #[Route('', name: 'create', methods: ['POST'])]
    #[OA\Post(
        summary: "Création d'un nouvel employé",
        tags: ['Employes'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: new Model(type: CreateEmployeInput::class))),
        responses: [
            new OA\Response(response: 201, description: 'Employé créé après validation', content: new OA\JsonContent(ref: new Model(type: EmployeOutput::class))),
            new OA\Response(response: 400, description: 'JSON invalide ou types impossibles à convertir'),
            new OA\Response(response: 422, description: 'Contraintes Assert sur les champs violées ou champs inconnus'),
        ],
    )]
    public function create(EmployeRepository $employerRepository, Request $request, SerializerInterface $serializer, ValidatorInterface $validator, EntityManagerInterface $em): JsonResponse
    {
        # Transformer le contenu du JSON de la requête en une instance de CreateEmployeInput
        try {
            $input = $serializer->deserialize($request->getContent(), CreateEmployeInput::class, 'json');
        } catch (SerializerExceptionInterface | \TypeError | \ValueError) {
            return $this->json(['success' => false, 'message' => 'Le payload n\'est pas valide (Types ou valeurs des champs)'], 400);
        }
        # Vérifier la validité des données via les assert de CreateEmployeInput
        $violations = $validator->validate($input);
        if (count($violations) > 0) {
            $details = [];
            foreach ($violations as $violation) {
                $details[] = ['field' => $violation->getPropertyPath(), 'message' => $violation->getMessage()];
            }
            return $this->json(['success' => false, 'message' => 'Le payload ne respecte pas les contraintes', 'details' => $details], 422);
        }

        # Vérifier qu'il n'y ait pas déjà l'email utilisé
        $existingEmploye = $employerRepository->findOneBy(['email' => $input->email]);

        if ($existingEmploye !== null) {
            return $this->json([
                'success' => false,
                'message' => 'Cet email est déjà utilisé.',
            ], 409);
        }
        # TODO : gérer la création sans mdp ou avec un mdp par défaut à modifier à la première connexion
        $employe = (new Employe())
            ->setNom($input->nom)
            ->setPrenom($input->prenom)
            ->setTelephone($input->telephone)
            ->setEmail($input->email)
            ->setPoste($input->poste)
            ->setPassword($input->password)
            ->setActif($input->actif);
        try {
            $em->persist($employe);
            $em->flush();
        } catch (\Throwable $e) {
            return $this->json(['success' => false, 'message' => 'Problème lors de la création.'], 500);
        }
        return $this->json(['success' => true, 'message' => 'Création réussie !', 'employé créé' => EmployeOutput::fromEntity($employe)], 201);
    }

    #[Route('/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[OA\Get(
        summary: 'Renvoie les détails d\'un employé',
        description: "Renvoie les détails d\'un employé s'il existe",
        tags: ['Employes'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'JSON de EmployeOutput',
                content: new OA\JsonContent(
                    type: 'object',
                    properties: [
                        new OA\Property(
                            property: 'success',
                            type: 'boolean',
                            example: true,
                        ),
                        new OA\Property(
                            property: 'data',
                            ref: new Model(type: EmployeOutput::class),
                        )
                    ]
                )
            ),
            new OA\Response(
                response: 404,
                description: "Employé introuvable."
            )
        ],
    )]
    public function show(EmployeRepository $employeRepository, int $id): JsonResponse
    {
        $employe = $employeRepository->find($id);
        if ($employe === null) {
            return $this->json(['success' => false, 'message' => 'Employé introuvable via l\'id : ' . $id . '.'], 404);
        }
        return $this->json(['success' => true, 'data' => EmployeOutput::fromEntity($employe)]);
    }
}
