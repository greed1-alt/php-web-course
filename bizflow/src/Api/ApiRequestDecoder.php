<?php

/*
 * Что это: Разбор JSON-тела запроса в DTO (ЛР 8).
 * Что делает: Проверяет Content-Type, разбирает JSON, отклоняет лишние поля и неверные типы, запускает
 *   Validator.
 */

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Exception\PartialDenormalizationException;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Превращает тело JSON-запроса в DTO. JSON никогда не попадает прямо в сущность:
 * 1) Content-Type только application/json (иначе 415);
 * 2) некорректный JSON или не объект — 400;
 * 3) поля, которых нет в DTO, — 400 (защита от mass assignment);
 * 4) неверные типы значений — 422;
 * 5) Validator по атрибутам DTO — 422.
 */
final readonly class ApiRequestDecoder
{
    public const int MAX_DEPTH = 16;

    public function __construct(
        private DenormalizerInterface $denormalizer,
        private ValidatorInterface $validator,
    ) {
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function decode(Request $request, string $class): object
    {
        if ($request->getContentTypeFormat() !== 'json') {
            throw new UnsupportedMediaTypeHttpException('Ожидается Content-Type: application/json.');
        }

        try {
            $data = json_decode($request->getContent(), true, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ApiProblemException::badRequest('Тело запроса — некорректный JSON.');
        }
        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw ApiProblemException::badRequest('Тело запроса должно быть JSON-объектом.');
        }

        $allowed = array_map(
            static fn (\ReflectionProperty $p): string => $p->getName(),
            array_filter((new \ReflectionClass($class))->getProperties(\ReflectionProperty::IS_PUBLIC), static fn (\ReflectionProperty $p) => !$p->isStatic()),
        );
        $extra = array_values(array_diff(array_map('strval', array_keys($data)), $allowed));
        if ($extra !== []) {
            throw ApiProblemException::badRequest(
                'В запросе есть неизвестные поля.',
                array_map(static fn (string $f): array => ['field' => $f, 'message' => 'Неизвестное поле. Допустимые: ' . implode(', ', $allowed) . '.'], $extra),
            );
        }

        try {
            $dto = $this->denormalizer->denormalize($data, $class, 'json', [
                DenormalizerInterface::COLLECT_DENORMALIZATION_ERRORS => true,
            ]);
        } catch (PartialDenormalizationException $e) {
            throw ApiProblemException::validation(array_map(
                static fn (NotNormalizableValueException $err): array => [
                    'field' => (string) $err->getPath(),
                    'message' => 'Неверный тип значения, ожидается: ' . implode(' или ', $err->getExpectedTypes() ?? ['другой тип']) . '.',
                ],
                $e->getErrors(),
            ));
        }

        if ($dto instanceof ProvidedFieldsAwareInterface) {
            $dto->setProvidedFields(array_map('strval', array_keys($data)));
        }

        $violations = $this->validator->validate($dto);
        if (count($violations) > 0) {
            $errors = [];
            foreach ($violations as $violation) {
                $errors[] = ['field' => $violation->getPropertyPath(), 'message' => (string) $violation->getMessage()];
            }
            throw ApiProblemException::validation($errors);
        }

        return $dto;
    }
}
