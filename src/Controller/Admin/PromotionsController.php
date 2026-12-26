<?php

namespace App\Controller\Admin;

use App\Entity\Billing\PromotionCode;
use App\Service\Promotions;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/** Codes promotionnels des abonnements. */
#[Route('/admin/promotions', name: 'app_admin_promotion')]
final class PromotionsController extends AbstractController
{
    private const NEW = ['code' => '', 'percent' => '', 'recurring' => false, 'max' => null, 'last_day' => '', 'active' => true];

    public function __construct(private readonly Promotions $promotions)
    {
    }

    #[Route('', name: 's', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/promotions.html.twig', ['promotions' => $this->promotions->findAll()]);
    }

    #[Route('/nouvelle', name: '_new', methods: ['GET', 'POST'])]
    #[Route('/{promotion}', name: '_edit', methods: ['GET', 'POST'])]
    #[IsCsrfTokenValid('admin_plan', tokenKey: '_csrf_token', methods: ['POST'])]
    public function form(Request $request, ?PromotionCode $promotion = null): Response
    {
        $data = $promotion ? $this->promotions->getData($promotion) : self::NEW;
        $isUsed = $promotion && $this->promotions->isUsed($promotion);
        $errors = [];
        if ($request->isMethod('POST')) {
            [$data, $errors] = $this->read($request, $promotion, $isUsed ? $data : null);
            if (!$errors) {
                $this->promotions->save($promotion, $data, $this->getUser()->getUserIdentifier());
                $this->addFlash('success', 'Le code est enregistré.');

                return $this->redirectToRoute('app_admin_promotions', status: 303);
            }
        }

        return $this->render('admin/promotion_form.html.twig', ['promotion' => $promotion, 'data' => $data, 'errors' => $errors, 'is_used' => $isUsed], new Response(status: $errors ? 422 : 200));
    }

    /**
     * @param array<string, mixed>|null $fixed valeurs d'un code déjà utilisé, dont la réduction ne change plus
     *
     * @return array{array<string, mixed>, array<string, string>} données et erreurs par champ
     */
    private function read(Request $request, ?PromotionCode $promotion, ?array $fixed): array
    {
        $post = $request->request;
        $errors = [];
        $data = [
            'code' => $fixed['code'] ?? Promotions::normalize($post->getString('code')),
            'percent' => $fixed['percent'] ?? $post->getString('percent'),
            'recurring' => $fixed['recurring'] ?? $post->getBoolean('recurring'),
            'last_day' => $post->getString('last_day'),
            'active' => $post->getBoolean('active'),
        ];
        if (!preg_match('/^[A-Z0-9-]{3,40}$/D', $data['code'])) {
            $errors['code'] = 'Indiquez de 3 à 40 caractères : lettres sans accent, chiffres et tirets.';
        } elseif ($this->promotions->isTaken($data['code'], $promotion)) {
            $errors['code'] = 'Ce code existe déjà.';
        }
        foreach (['percent' => [$data['percent'], 100], 'max' => [trim($post->getString('max')), 100000]] as $field => [$value, $limit]) {
            $number = filter_var($value, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $limit]]);
            $isEmpty = 'max' === $field && '' === $value;
            $data[$field] = $isEmpty ? null : (false === $number ? $value : $number);
            if (false === $number && !$isEmpty) {
                $errors[$field] = \sprintf('Indiquez un nombre entre 1 et %d.', $limit);
            }
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $data['last_day']);
        if ('' !== $data['last_day'] && (!$date || $date->format('Y-m-d') !== $data['last_day'])) {
            $errors['last_day'] = 'Indiquez une date valide.';
        }

        return [$data, $errors];
    }
}
