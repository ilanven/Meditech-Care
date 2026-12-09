<?php

declare(strict_types=1);

namespace App\Dto\Employe;

use App\Enum\Poste;
use OpenApi\Attributes as OA;
use Symfony\Component\Validator\Constraints as Assert;

/** Contrat d'entrée de Patch */
#[OA\Schema(description: 'Modification partielle : seuls les champs fournis sont modifiés.')]
final class PatchEmployeInput
{
    #[Assert\Length(min: 2, max: 255)]
    #[OA\Property(type: 'string', minLength: 2, maxLength: 255, example: 'Dupont')]
    public ?string $nom = null;

    #[Assert\Length(min: 2, max: 255)]
    #[OA\Property(type: 'string', minLength: 2, maxLength: 255, example: 'Jean')]
    public ?string $prenom = null;

    #[Assert\Length(min: 8, max: 20)]
    #[OA\Property(type: 'string', minLength: 8, maxLength: 20, example: '+33601020304')]
    public ?string $telephone = null;

    #[Assert\Email(message: 'L\'email doit être valide')]
    #[Assert\Length(min: 2, max: 180)]
    #[OA\Property(type: 'string', minLength: 2, maxLength: 180, example: 'jean.dupont@email.com')]
    public ?string $email = null;

    #[OA\Property(
        type: 'string',
        enum: Poste::class,
        example: Poste::Technicien
    )]
    public ?Poste $poste = null;

    # TODO : Appliquer une politique de mot de passe plus robuste et précise
    #[Assert\Length(min: 12, max: 40)]
    #[OA\Property(type: 'string', minLength: 12, maxLength: 40, example: 'MotDePasse123')]
    public ?string $password = null;

    #[OA\Property(type: 'boolean', default: true, example: true)]
    public ?bool $actif = null;
}
