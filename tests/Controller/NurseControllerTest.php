<?php

namespace App\Tests\Controller;

use App\Entity\Nurse;
use App\Repository\NurseRepository;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class NurseControllerTest extends WebTestCase
{
    public function testIndex(): void
    {
        $client = static::createClient();
        $client->request('GET', '/nurse');

        self::assertResponseIsSuccessful();
    }

    public function testGetAllReturnsNurseDetailsWithoutPasswords(): void
    {
        $client = static::createClient();
        $nurse = $this->createNurse('Ana Garcia', 'nurse1');
        $nurseRepository = $this->createMock(NurseRepository::class);
        $nurseRepository->expects(self::once())
            ->method('findPage')
            ->with(1, 50)
            ->willReturn(['items' => [$nurse], 'hasNext' => false]);
        static::getContainer()->set(NurseRepository::class, $nurseRepository);

        $client->request('GET', '/nurse/index');

        self::assertResponseIsSuccessful();

        $nurses = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([[
            'id' => null,
            'name' => 'Ana Garcia',
            'username' => 'nurse1',
            'createdAt' => '2026-10-20 09:00:00',
            'updatedAt' => '2026-10-20 09:00:00',
            'profileImage' => null,
            'email' => 'ana.garcia@example.com',
            'status' => 'active',
        ]], $nurses);
        self::assertSame('1', $client->getResponse()->headers->get('X-Page'));
        self::assertSame('50', $client->getResponse()->headers->get('X-Per-Page'));
    }

    public function testGetAllProvidesPaginationLinksWithoutChangingResponseShape(): void
    {
        $client = static::createClient();
        $nurse = $this->createNurse('Ana Garcia', 'nurse1');
        $nurseRepository = $this->createMock(NurseRepository::class);
        $nurseRepository->expects(self::once())
            ->method('findPage')
            ->with(2, 1)
            ->willReturn(['items' => [$nurse], 'hasNext' => true]);
        static::getContainer()->set(NurseRepository::class, $nurseRepository);

        $client->request('GET', '/nurse/index?page=2&limit=1');

        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString(
            '[{"id":null,"name":"Ana Garcia","username":"nurse1","createdAt":"2026-10-20 09:00:00","updatedAt":"2026-10-20 09:00:00","profileImage":null,"email":"ana.garcia@example.com","status":"active"}]',
            $client->getResponse()->getContent(),
        );
        self::assertSame(
            '</nurse/index?page=1&limit=1>; rel="prev", </nurse/index?page=3&limit=1>; rel="next"',
            $client->getResponse()->headers->get('Link'),
        );
    }

    public function testGetAllRejectsInvalidPaginationParameters(): void
    {
        $client = static::createClient();
        $nurseRepository = $this->createMock(NurseRepository::class);
        $nurseRepository->expects(self::never())->method('findPage');
        static::getContainer()->set(NurseRepository::class, $nurseRepository);

        $client->request('GET', '/nurse/index?page=0&limit=101');

        self::assertResponseStatusCodeSame(400);
    }

    public function testFindByIdReturnsNurseDetailsWithoutPasswordWhenNurseExists(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $nurse = $this->createNurse('Ana Garcia', 'nurse1');
        (new \ReflectionProperty(Nurse::class, 'id'))->setValue($nurse, 1);
        $nurseRepository = $this->createMock(NurseRepository::class);
        $nurseRepository->method('validateCredentials')->with('nurse1', 'secret')->willReturn(true);
        $nurseRepository->method('findByUsername')->with('nurse1')->willReturn($nurse);
        $nurseRepository->method('find')->with(1)->willReturn($nurse);
        static::getContainer()->set(NurseRepository::class, $nurseRepository);

        $client->jsonRequest('POST', '/nurse/login', [
            'username' => 'nurse1',
            'password' => 'secret',
        ]);
        self::assertResponseIsSuccessful();

        $client->request('GET', '/nurse/id/1');

        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString(
            '{"id":1,"name":"Ana Garcia","username":"nurse1","createdAt":"2026-10-20 09:00:00","updatedAt":"2026-10-20 09:00:00","profileImage":null,"email":"ana.garcia@example.com","status":"active"}',
            $client->getResponse()->getContent()
        );
    }

    public function testFindByIdReturnsNotFoundWhenNurseDoesNotExist(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $nurse = $this->createNurse('Ana Garcia', 'nurse1');
        (new \ReflectionProperty(Nurse::class, 'id'))->setValue($nurse, 123);
        $nurseRepository = $this->createMock(NurseRepository::class);
        $nurseRepository->method('validateCredentials')->with('nurse1', 'secret')->willReturn(true);
        $nurseRepository->method('findByUsername')->with('nurse1')->willReturn($nurse);
        $nurseRepository->method('find')->with(123)->willReturn(null);
        static::getContainer()->set(NurseRepository::class, $nurseRepository);

        $client->jsonRequest('POST', '/nurse/login', [
            'username' => 'nurse1',
            'password' => 'secret',
        ]);
        self::assertResponseIsSuccessful();

        $client->request('GET', '/nurse/id/123');

        self::assertResponseStatusCodeSame(404);
        self::assertJsonStringEqualsJsonString(
            '{"success":false,"message":"Enfermera no encontrada"}',
            $client->getResponse()->getContent()
        );
    }

    public function testFindByIdReturnsUnauthorizedWhenNotLoggedIn(): void
    {
        $client = static::createClient();
        $nurseRepository = $this->createMock(NurseRepository::class);
        $nurseRepository->expects(self::never())->method('find');
        static::getContainer()->set(NurseRepository::class, $nurseRepository);

        $client->request('GET', '/nurse/id/1');

        self::assertResponseStatusCodeSame(401);
        self::assertJsonStringEqualsJsonString(
            '{"success":false,"message":"No autorizado"}',
            $client->getResponse()->getContent()
        );
    }

    public function testFindByIdReturnsForbiddenWhenRequestingAnotherNursesProfile(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $nurse = $this->createNurse('Ana Garcia', 'nurse1');
        (new \ReflectionProperty(Nurse::class, 'id'))->setValue($nurse, 1);
        $nurseRepository = $this->createMock(NurseRepository::class);
        $nurseRepository->method('validateCredentials')->with('nurse1', 'secret')->willReturn(true);
        $nurseRepository->method('findByUsername')->with('nurse1')->willReturn($nurse);
        $nurseRepository->expects(self::never())->method('find');
        static::getContainer()->set(NurseRepository::class, $nurseRepository);

        $client->jsonRequest('POST', '/nurse/login', [
            'username' => 'nurse1',
            'password' => 'secret',
        ]);
        self::assertResponseIsSuccessful();

        $client->request('GET', '/nurse/id/2');

        self::assertResponseStatusCodeSame(403);
        self::assertJsonStringEqualsJsonString(
            '{"success":false,"message":"No tienes permiso para acceder a este perfil"}',
            $client->getResponse()->getContent()
        );
    }

    public function testDeleteRemovesNurseAndReturnsSuccess(): void
    {
        $client = static::createClient();
        $nurse = $this->createNurse('Ana Garcia', 'nurse1');
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('find')->with(Nurse::class, 1)->willReturn($nurse);
        $entityManager->expects($this->once())->method('remove')->with($nurse);
        $entityManager->expects($this->once())->method('flush');
        static::getContainer()->set(EntityManagerInterface::class, $entityManager);

        $client->request('DELETE', '/nurse/delete/1');

        self::assertResponseStatusCodeSame(200);
        self::assertJsonStringEqualsJsonString(
            '{"success":true,"message":"Enfermera eliminada"}',
            $client->getResponse()->getContent()
        );
    }

    public function testDeleteReturnsNotFoundWhenNurseDoesNotExist(): void
    {
        $client = static::createClient();
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('find')->with(Nurse::class, 404)->willReturn(null);
        $entityManager->expects($this->never())->method('remove');
        $entityManager->expects($this->never())->method('flush');
        static::getContainer()->set(EntityManagerInterface::class, $entityManager);

        $client->request('DELETE', '/nurse/delete/404');

        self::assertResponseStatusCodeSame(404);
        self::assertJsonStringEqualsJsonString(
            '{"success":false,"message":"Enfermera no encontrada"}',
            $client->getResponse()->getContent()
        );
    }

    public function testUpdateReturnsUpdatedNurseWithoutPassword(): void
    {
        $client = static::createClient();
        $nurse = $this->createNurse('Ana Garcia', 'nurse1');
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('find')->with(Nurse::class, 1)->willReturn($nurse);
        $entityManager->expects($this->once())->method('persist')->with($nurse);
        $entityManager->expects($this->once())->method('flush');
        static::getContainer()->set(EntityManagerInterface::class, $entityManager);

        $client->jsonRequest('PUT', '/nurse/1', [
            'name' => 'Ana Maria Garcia',
            'username' => 'ana.garcia',
            'email' => 'ana.maria@example.com',
            'status' => 'inactive',
            'profileImage' => 'https://example.com/ana.png',
            'password' => 'replacement-secret',
        ]);

        self::assertResponseStatusCodeSame(200);
        $response = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('Ana Maria Garcia', $response['name']);
        self::assertSame('ana.garcia', $response['username']);
        self::assertSame('ana.maria@example.com', $response['email']);
        self::assertSame('inactive', $response['status']);
        self::assertSame('https://example.com/ana.png', $response['profileImage']);
        self::assertArrayNotHasKey('password', $response);
        self::assertStringNotContainsString('replacement-secret', $client->getResponse()->getContent());
        self::assertSame('replacement-secret', $nurse->getPassword());
    }

    public function testUpdateReturnsNotFoundWhenNurseDoesNotExist(): void
    {
        $client = static::createClient();
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('find')->with(Nurse::class, 404)->willReturn(null);
        $entityManager->expects($this->never())->method('flush');
        static::getContainer()->set(EntityManagerInterface::class, $entityManager);

        $client->jsonRequest('PUT', '/nurse/404', [
            'name' => 'Ana Garcia',
            'username' => 'nurse1',
            'email' => 'ana.garcia@example.com',
            'status' => 'active',
        ]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testUpdateReturnsBadRequestForInvalidJson(): void
    {
        $client = static::createClient();
        $client->request('PUT', '/nurse/1', server: ['CONTENT_TYPE' => 'application/json'], content: '{');

        self::assertResponseStatusCodeSame(400);
    }

    public function testUpdateReturnsBadRequestWhenRequiredDataIsMissing(): void
    {
        $client = static::createClient();
        $client->jsonRequest('PUT', '/nurse/1', [
            'name' => 'Ana Garcia',
            'username' => 'nurse1',
            'email' => 'ana.garcia@example.com',
        ]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testUpdateReturnsBadRequestForInvalidEmail(): void
    {
        $client = static::createClient();
        $client->jsonRequest('PUT', '/nurse/1', [
            'name' => 'Ana Garcia',
            'username' => 'nurse1',
            'email' => 'not-an-email',
            'status' => 'active',
        ]);

        self::assertResponseStatusCodeSame(400);
    }

    public function testFindByIdReturnsNurseWhenItExists(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $nurse = $this->createNurse('Ana Garcia', 'nurse1');
        (new \ReflectionProperty(Nurse::class, 'id'))->setValue($nurse, 1);
        $nurseRepository = $this->createMock(NurseRepository::class);
        $nurseRepository->method('validateCredentials')->with('nurse1', 'secret')->willReturn(true);
        $nurseRepository->method('findByUsername')->with('nurse1')->willReturn($nurse);
        $nurseRepository->method('find')->with(1)->willReturn($nurse);
        static::getContainer()->set(NurseRepository::class, $nurseRepository);

        $client->jsonRequest('POST', '/nurse/login', [
            'username' => 'nurse1',
            'password' => 'secret',
        ]);
        self::assertResponseIsSuccessful();

        $client->request('GET', '/nurse/id/1');

        self::assertResponseStatusCodeSame(200);
        $response = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('Ana Garcia', $response['name']);
        self::assertArrayNotHasKey('password', $response);
    }

    public function testFindByIdRouteReturnsNotFoundWhenNurseDoesNotExist(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $nurse = $this->createNurse('Ana Garcia', 'nurse1');
        (new \ReflectionProperty(Nurse::class, 'id'))->setValue($nurse, 404);
        $nurseRepository = $this->createMock(NurseRepository::class);
        $nurseRepository->method('validateCredentials')->with('nurse1', 'secret')->willReturn(true);
        $nurseRepository->method('findByUsername')->with('nurse1')->willReturn($nurse);
        $nurseRepository->method('find')->with(404)->willReturn(null);
        static::getContainer()->set(NurseRepository::class, $nurseRepository);

        $client->jsonRequest('POST', '/nurse/login', [
            'username' => 'nurse1',
            'password' => 'secret',
        ]);
        self::assertResponseIsSuccessful();

        $client->request('GET', '/nurse/id/404');

        self::assertResponseStatusCodeSame(404);
        self::assertJsonStringEqualsJsonString(
            '{"success":false,"message":"Enfermera no encontrada"}',
            $client->getResponse()->getContent()
        );
    }

    public function testFindByNameRouteLooksUpExactUsername(): void
    {
        $client = static::createClient();
        $nurse = $this->createNurse('Ana Garcia', 'nurse1');
        $nurseRepository = $this->createMock(NurseRepository::class);
        $nurseRepository->method('findByUsername')->with('nurse1')->willReturn($nurse);
        static::getContainer()->set(NurseRepository::class, $nurseRepository);

        $client->request('GET', '/nurse/name/nurse1');

        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString(
            '{"id":null,"name":"Ana Garcia","username":"nurse1","createdAt":"2026-10-20 09:00:00","updatedAt":"2026-10-20 09:00:00","profileImage":null,"email":"ana.garcia@example.com","status":"active"}',
            $client->getResponse()->getContent()
        );
    }

    public function testFindByNameRouteReturnsNotFoundWhenUsernameDoesNotExist(): void
    {
        $client = static::createClient();
        $nurseRepository = $this->createMock(NurseRepository::class);
        $nurseRepository->method('findByUsername')->willReturn(null);
        static::getContainer()->set(NurseRepository::class, $nurseRepository);
        $client->request('GET', '/nurse/name/noexiste');

        self::assertResponseStatusCodeSame(404);
        self::assertJsonStringEqualsJsonString(
            '{"success":false,"message":"Enfermera no encontrada"}',
            $client->getResponse()->getContent()
        );
    }

    public function testFindByNameRouteWithBlankUsernameReturnsBadRequest(): void
    {
        $client = static::createClient();
        $client->request('GET', '/nurse/name/%20');

        self::assertResponseStatusCodeSame(400);
    }

    public function testLoginWithValidCredentials(): void
    {
        $client = static::createClient();
        $nurseRepository = $this->createMock(NurseRepository::class);
        $nurseRepository->method('validateCredentials')->with('nurse1', 'n1pass')->willReturn(true);
        static::getContainer()->set(NurseRepository::class, $nurseRepository);
        $client->jsonRequest('POST', '/nurse/login', [
            'username' => 'nurse1',
            'password' => 'n1pass',
        ]);

        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString(
            '{"success":true,"message":"Credenciales correctas"}',
            $client->getResponse()->getContent()
        );
    }

    public function testLoginWithAnotherNurseAccount(): void
    {
        $client = static::createClient();
        $nurseRepository = $this->createMock(NurseRepository::class);
        $nurseRepository->method('validateCredentials')->with('nurse3', 'n3pass')->willReturn(true);
        static::getContainer()->set(NurseRepository::class, $nurseRepository);
        $client->jsonRequest('POST', '/nurse/login', [
            'username' => 'nurse3',
            'password' => 'n3pass',
        ]);

        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString(
            '{"success":true,"message":"Credenciales correctas"}',
            $client->getResponse()->getContent()
        );
    }

    public function testLoginWithInvalidCredentials(): void
    {
        $client = static::createClient();
        $nurseRepository = $this->createMock(NurseRepository::class);
        $nurseRepository->method('validateCredentials')->willReturn(false);
        static::getContainer()->set(NurseRepository::class, $nurseRepository);
        $client->jsonRequest('POST', '/nurse/login', [
            'username' => 'nurse1',
            'password' => 'incorrecta',
        ]);

        self::assertResponseStatusCodeSame(401);
        self::assertJsonStringEqualsJsonString(
            '{"success":false,"message":"Credenciales incorrectas"}',
            $client->getResponse()->getContent()
        );
    }

    public function testCreateNurseReturnsInternalServerErrorWhenDuplicateCheckFails(): void
    {
        $client = static::createClient();
        $nurseRepository = $this->createMock(NurseRepository::class);
        $nurseRepository->method('findByUsername')->willThrowException(
            new class('Database unavailable') extends \RuntimeException implements DBALException {}
        );
        $nurseRepository->expects(self::never())->method('save');
        static::getContainer()->set(NurseRepository::class, $nurseRepository);

        $client->jsonRequest('POST', '/nurse', [
            'name' => 'Laura Martinez',
            'username' => 'nurse2001',
            'password' => 'n2001pass',
            'email' => 'laura.martinez@example.com',
        ]);

        self::assertResponseStatusCodeSame(500);
        self::assertJsonStringEqualsJsonString(
            '{"success":false,"message":"No se ha podido registrar la enfermera"}',
            $client->getResponse()->getContent()
        );
    }

    private function createNurse(string $name, string $username): Nurse
    {
        return (new Nurse())
            ->setName($name)
            ->setUsername($username)
            ->setPassword('secret')
            ->setCreatedAt(new \DateTimeImmutable('2026-10-20 09:00:00'))
            ->setUpdatedAt(new \DateTimeImmutable('2026-10-20 09:00:00'))
            ->setEmail('ana.garcia@example.com')
            ->setStatus('active');
    }
}
