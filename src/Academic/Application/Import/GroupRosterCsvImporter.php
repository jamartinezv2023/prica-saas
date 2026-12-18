<?php

declare(strict_types=1);

namespace App\Academic\Application\Import;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicGroup;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Enrollment;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Student;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class GroupRosterCsvImporter
{
    private const MAX_ROWS = 3000;
    private const MAX_BYTES = 5_242_880;

    /**
     * @return array{
     *     processed:int,
     *     created_students:int,
     *     updated_students:int,
     *     created_enrollments:int,
     *     existing_enrollments:int
     * }
     */
    public function import(
        UploadedFile $file,
        Tenant $tenant,
        AcademicGroup $group
    ): array {
        if ($file->getSize() > self::MAX_BYTES) {
            throw new \InvalidArgumentException(
                'El CSV no puede superar 5 MB.'
            );
        }

        if (!$group->tenant()->id()->equals($tenant->id())) {
            throw new \InvalidArgumentException(
                'El grupo no pertenece a la institución autenticada.'
            );
        }

        $rows = $this->parse($file);

        $studentRepository = $this->entityManager
            ->getRepository(Student::class);

        $enrollmentRepository = $this->entityManager
            ->getRepository(Enrollment::class);

        $createdStudents = 0;
        $updatedStudents = 0;
        $createdEnrollments = 0;
        $existingEnrollments = 0;

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {
            foreach ($rows as $row) {
                $student = $studentRepository->findOneBy([
                    'tenant' => $tenant,
                    'institutionalCode' => $row['codigo_estudiante'],
                ]);

                if (!$student instanceof Student) {
                    $student = new Student(
                        $tenant,
                        $row['codigo_estudiante'],
                        $row['nombres'],
                        $row['apellidos'],
                        $row['tipo_documento'],
                        $row['numero_documento'],
                        $row['email']
                    );

                    $this->entityManager->persist($student);
                    ++$createdStudents;
                } else {
                    if (!$student->tenant()->id()->equals($tenant->id())) {
                        throw new \DomainException('Conflicto de institución para el estudiante del CSV.');
                    }

                    if (
                        null !== $student->documentNumber()
                        && null !== $row['numero_documento']
                        && (
                            $student->documentNumber() !== $row['numero_documento']
                            || $student->documentType() !== $row['tipo_documento']
                        )
                    ) {
                        throw new \DomainException('Conflicto de identidad: documento diferente para el código institucional.');
                    }

                    $student->updateProfile(
                        $row['nombres'],
                        $row['apellidos'],
                        $row['tipo_documento'],
                        $row['numero_documento'],
                        $row['email']
                    );
                    ++$updatedStudents;
                }

                $enrollment = $enrollmentRepository->findOneBy([
                    'tenant' => $tenant,
                    'student' => $student,
                    'academicGroup' => $group,
                ]);

                if (!$enrollment instanceof Enrollment) {
                    $enrollment = new Enrollment(
                        $tenant,
                        $student,
                        $group
                    );

                    $this->entityManager->persist($enrollment);
                    ++$createdEnrollments;
                } else {
                    if (!$enrollment->tenant()->id()->equals($tenant->id())) {
                        throw new \DomainException('Conflicto de institución para la matrícula existente.');
                    }

                    if (Enrollment::STATUS_ACTIVE !== $enrollment->status()) {
                        throw new \DomainException(sprintf(
                            'La matrícula existente no puede reactivarse mediante CSV (estado: %s).',
                            $enrollment->status()
                        ));
                    }

                    ++$existingEnrollments;
                }
            }

            $this->entityManager->flush();
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            $this->entityManager->clear();

            throw $exception;
        }

        return [
            'processed' => count($rows),
            'created_students' => $createdStudents,
            'updated_students' => $updatedStudents,
            'created_enrollments' => $createdEnrollments,
            'existing_enrollments' => $existingEnrollments,
        ];
    }


    /**
     * Build a read-only preview. This method never persists, flushes,
     * starts a transaction, commits, rolls back, or mutates entities.
     *
     * @return array{
     *     contract_version:string,
     *     processed:int,
     *     new_students:int,
     *     existing_students:int,
     *     new_enrollments:int,
     *     existing_enrollments:int,
     *     rows:list<array{
     *         codigo_estudiante:string,
     *         nombres:string,
     *         apellidos:string,
     *         email:?string,
     *         student_action:string,
     *         enrollment_action:string
     *     }>
     * }
     */
    public function preview(
        UploadedFile $file,
        Tenant $tenant,
        AcademicGroup $group
    ): array {
        if ($file->getSize() > self::MAX_BYTES) {
            throw new \InvalidArgumentException(
                'El CSV no puede superar 5 MB.'
            );
        }

        if (!$group->tenant()->id()->equals($tenant->id())) {
            throw new \InvalidArgumentException(
                'El grupo no pertenece a la institución autenticada.'
            );
        }

        $rows = $this->parse($file);
        $studentRepository = $this->entityManager->getRepository(Student::class);
        $enrollmentRepository = $this->entityManager->getRepository(Enrollment::class);

        $newStudents = 0;
        $existingStudents = 0;
        $newEnrollments = 0;
        $existingEnrollments = 0;
        $previewRows = [];

        foreach ($rows as $row) {
            $student = $studentRepository->findOneBy([
                'tenant' => $tenant,
                'institutionalCode' => $row['codigo_estudiante'],
            ]);

            if ($student instanceof Student) {
                if (!$student->tenant()->id()->equals($tenant->id())) {
                    throw new \DomainException('Conflicto de institución para el estudiante del CSV.');
                }

                if (
                    null !== $student->documentNumber()
                    && null !== $row['numero_documento']
                    && (
                        $student->documentNumber() !== $row['numero_documento']
                        || $student->documentType() !== $row['tipo_documento']
                    )
                ) {
                    throw new \DomainException('Conflicto de identidad: documento diferente para el código institucional.');
                }

                ++$existingStudents;

                $enrollment = $enrollmentRepository->findOneBy([
                    'tenant' => $tenant,
                    'student' => $student,
                    'academicGroup' => $group,
                ]);

                if ($enrollment instanceof Enrollment) {
                    if (!$enrollment->tenant()->id()->equals($tenant->id())) {
                        throw new \DomainException('Conflicto de institución para la matrícula existente.');
                    }

                    if (Enrollment::STATUS_ACTIVE !== $enrollment->status()) {
                        throw new \DomainException(sprintf(
                            'La matrícula existente no puede reactivarse mediante CSV (estado: %s).',
                            $enrollment->status()
                        ));
                    }

                    ++$existingEnrollments;
                    $enrollmentAction = 'existing';
                } else {
                    ++$newEnrollments;
                    $enrollmentAction = 'create';
                }

                $studentAction = 'update';
            } else {
                ++$newStudents;
                ++$newEnrollments;
                $studentAction = 'create';
                $enrollmentAction = 'create';
            }

            $previewRows[] = [
                'codigo_estudiante' => $row['codigo_estudiante'],
                'nombres' => $row['nombres'],
                'apellidos' => $row['apellidos'],
                'email' => $row['email'],
                'student_action' => $studentAction,
                'enrollment_action' => $enrollmentAction,
            ];
        }

        return [
            'contract_version' => GroupRosterCsvContract::VERSION,
            'processed' => count($rows),
            'new_students' => $newStudents,
            'existing_students' => $existingStudents,
            'new_enrollments' => $newEnrollments,
            'existing_enrollments' => $existingEnrollments,
            'rows' => $previewRows,
        ];
    }

    public function __construct(
        private readonly EntityManagerInterface $entityManager
    ) {
    }

    /**
     * @return list<array{
     *     codigo_estudiante:string,
     *     tipo_documento:?string,
     *     numero_documento:?string,
     *     nombres:string,
     *     apellidos:string,
     *     email:?string
     * }>
     */
    private function parse(UploadedFile $file): array
    {
        $raw = file_get_contents($file->getPathname());

        if (false === $raw || '' === $raw) {
            throw new \InvalidArgumentException(
                'El archivo CSV está vacío o no puede leerse.'
            );
        }

        if (!mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding(
                $raw,
                'UTF-8',
                'Windows-1252,ISO-8859-1'
            );
        }

        if (false === $raw) {
            throw new \InvalidArgumentException('No fue posible convertir la codificación del CSV.');
        }

        $stream = fopen('php://temp', 'w+b');

        if (false === $stream) {
            throw new \RuntimeException(
                'No fue posible preparar el CSV.'
            );
        }

        if (fwrite($stream, $raw) !== strlen($raw) || !rewind($stream)) {
            fclose($stream);
            throw new \RuntimeException('No fue posible preparar el contenido completo del CSV.');
        }

        $firstLine = fgets($stream);

        if (false === $firstLine) {
            fclose($stream);
            throw new \InvalidArgumentException('El CSV no contiene encabezado.');
        }

        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',')
            ? ';'
            : ',';

        rewind($stream);

        $header = fgetcsv($stream, 0, $delimiter, '"', '\\');

        if (!is_array($header)) {
            fclose($stream);
            throw new \InvalidArgumentException(
                'No fue posible leer el encabezado del CSV.'
            );
        }

        $header = array_map(
            static function (mixed $value): string {
                $value = trim((string) $value);
                $value = preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;

                return mb_strtolower($value);
            },
            $header
        );

        $expected = GroupRosterCsvContract::HEADER;

        if ($header !== $expected) {
            fclose($stream);

            throw new \InvalidArgumentException(
                'Encabezado inválido. Use exactamente: '
                . implode(',', $expected)
            );
        }

        $rows = [];
        $codes = [];
        $lineNumber = 1;

        while (($values = fgetcsv($stream, 0, $delimiter, '"', '\\')) !== false) {
            ++$lineNumber;

            if (
                1 === count($values)
                && '' === trim((string) $values[0])
            ) {
                continue;
            }

            if (count($values) !== count($expected)) {
                fclose($stream);
                throw new \InvalidArgumentException(
                    sprintf(
                        'La fila %d no tiene %d columnas.',
                        $lineNumber,
                        count($expected)
                    )
                );
            }

            $row = array_combine($expected, $values);

            $row = array_map(
                static fn (mixed $value): string => trim((string) $value),
                $row
            );

            if (
                '' === $row['codigo_estudiante']
                || '' === $row['nombres']
                || '' === $row['apellidos']
            ) {
                fclose($stream);
                throw new \InvalidArgumentException(
                    sprintf(
                        'Fila %d: código, nombres y apellidos son obligatorios.',
                        $lineNumber
                    )
                );
            }

            $normalizedCode = mb_strtoupper($row['codigo_estudiante']);

            if (isset($codes[$normalizedCode])) {
                fclose($stream);
                throw new \InvalidArgumentException(
                    sprintf(
                        'Fila %d: código de estudiante duplicado en el CSV.',
                        $lineNumber
                    )
                );
            }

            $codes[$normalizedCode] = true;

            if (
                '' !== $row['email']
                && false === filter_var(
                    $row['email'],
                    FILTER_VALIDATE_EMAIL
                )
            ) {
                fclose($stream);
                throw new \InvalidArgumentException(
                    sprintf(
                        'Fila %d: correo electrónico no válido.',
                        $lineNumber
                    )
                );
            }

            $rows[] = [
                'codigo_estudiante' => $row['codigo_estudiante'],
                'tipo_documento' => '' === $row['tipo_documento']
                    ? null
                    : $row['tipo_documento'],
                'numero_documento' => '' === $row['numero_documento']
                    ? null
                    : $row['numero_documento'],
                'nombres' => $row['nombres'],
                'apellidos' => $row['apellidos'],
                'email' => '' === $row['email']
                    ? null
                    : $row['email'],
            ];

            if (count($rows) > self::MAX_ROWS) {
                fclose($stream);
                throw new \InvalidArgumentException(
                    'El CSV supera el máximo de 3000 estudiantes.'
                );
            }
        }

        fclose($stream);

        if ([] === $rows) {
            throw new \InvalidArgumentException(
                'El CSV no contiene estudiantes para importar.'
            );
        }

        return $rows;
    }
}
