<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Dto\Employe\CreateEmployeInput;
use App\Dto\Employe\EmployeOutput;
use App\Dto\Employe\PatchEmployeInput;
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
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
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
    public function index(EmployeRepository $employeRepository): JsonResponse
    {
        $employes = $employeRepository->findBy([], ['nom' => 'ASC']);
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
    public function create(EmployeRepository $employeRepository, Request $request, SerializerInterface $serializer, ValidatorInterface $validator, EntityManagerInterface $em, UserPasswordHasherInterface $passwordHasher): JsonResponse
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
        $existingEmploye = $employeRepository->findOneBy(['email' => $input->email]);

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
            ->setPassword( $passwordHasher->hashPassword($employe, $input->password)),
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

    #[Route('/{id}', name: 'patch', requirements: ['id' => '\d+'], methods: ['PATCH'])]
    #[OA\Patch(
        summary: 'Modifier partiellement un employé',
        description: 'Envoyer un objet JSON contenant seulement les champs à changer.',
        tags: ['Employes'],
        parameters: [new OA\Parameter(
            name: 'id',
            in: 'path',
            required: true,
            description: 'Identifiant de l\'employe à modifier.',
            schema: new OA\Schema(type: 'integer', minimum: 1),
            example: 1,
        )],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'Exemple : changer uniquement le téléphone.',
            content: new OA\JsonContent(ref: new Model(type: PatchEmployeInput::class), example: ['telephone' => '0601234567']),
        ),
        responses: [],
    )]
    public function patch(int $id, Request $request, EmployeRepository $employeRepository, SerializerInterface $serializer, ValidatorInterface $validator, UserPasswordHasherInterface $passwordHasher): JsonResponse
    {
        # Vérifier le payload d'entrée
        # Transformer le contenu du JSON de la requête en une instance de PatchEmployeInput.
        # Les champs non présents dans le payload (donc à ne pas modifier) valent null dans l'instance de PatchEmployeInput
        try {
            $input = $serializer->deserialize($request->getContent(), PatchEmployeInput::class, 'json');
        } catch (SerializerExceptionInterface | \TypeError | \ValueError) {
            return $this->json(['success' => false, 'message' => 'Le payload n\'est pas valide (Types ou valeurs des champs)'], 400);
        }
        # Vérifier la validité des données via les assert de PatchEmployeInput
        $violations = $validator->validate($input);
        if (count($violations) > 0) {
            $details = [];
            foreach ($violations as $violation) {
                $details[] = ['field' => $violation->getPropertyPath(), 'message' => $violation->getMessage()];
            }
            return $this->json(['success' => false, 'message' => 'Le payload ne respecte pas les contraintes', 'details' => $details], 422);
        }

        # Si modification d'email, vérifier que le nouvel email ne soit pas déjà utilisé
        if ($input?->email) {
            $existingEmploye = $employeRepository->findOneBy(['email' => $input->email]);
            if ($existingEmploye !== null) {
                return $this->json([
                    'success' => false,
                    'message' => 'Cet email est déjà utilisé.',
                ], 409);
            }
        }

        # Récupérer l'employé concerné via son id
        $employe = $employeRepository->find($id);
        if ($employe === null) {
            return $this->json(['success' => false, 'message' => 'Employé introuvable via l\'id : ' . $id . '.'], 404);
        }

        # Remplacer les champs spécifiés par leur valeur, déjà validée
        if ($input->nom !== null) {
            $employe->setNom($input->nom);
        }

        if ($input->prenom !== null) {
            $employe->setPrenom($input->prenom);
        }

        if ($input->telephone !== null) {
            $employe->setTelephone($input->telephone);
        }

        if ($input->email !== null) {
            $employe->setEmail($input->email);
        }

        if ($input->poste !== null) {
            $employe->setPoste($input->poste);
        }

        if ($input->actif !== null) {
            $employe->setActif($input->actif);
        }

        if ($input->password !== null) {
            $employe->setPassword(
                $passwordHasher->hashPassword($employe, $input->password),
            );
        }

        return $this->json(['success' => true, 'message' => 'Création réussie !', 'employé créé' => EmployeOutput::fromEntity($employe)], 201);
    }
}
