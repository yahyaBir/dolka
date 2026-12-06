<?php

namespace App\Entity;

use App\Enum\Department;
use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
#[UniqueEntity(fields: ['username'], message: 'Bu kullanıcı adı zaten kullanılıyor.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    public const ROLE_ADMIN = 'ROLE_ADMIN';
    public const ROLE_DEPO = 'ROLE_DEPO';
    public const ROLE_USER = 'ROLE_USER';

    /** Rol seçenekleri: etiket => rol. ROLE_USER herkese otomatik verilir. */
    public const ROLE_CHOICES = [
        'Çalışan' => self::ROLE_USER,
        'Depo sorumlusu' => self::ROLE_DEPO,
        'Yönetici' => self::ROLE_ADMIN,
    ];

    private const TR_TO_ASCII = [
        'ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'İ' => 'i',
        'ö' => 'o', 'Ö' => 'o', 'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 60, unique: true)]
    #[Assert\NotBlank(message: 'Kullanıcı adı boş olamaz.')]
    #[Assert\Length(min: 3, max: 60)]
    #[Assert\Regex(pattern: '/^[a-z0-9._-]+$/', message: 'Yalnızca küçük harf, rakam, nokta, tire ve alt çizgi kullanın.')]
    private string $username = '';

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Ad soyad boş olamaz.')]
    #[Assert\Length(max: 120)]
    private string $fullName = '';

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    #[ORM\Column]
    private string $password = '';

    #[ORM\Column(nullable: true, enumType: Department::class)]
    private ?Department $department = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[Assert\Length(max: 30)]
    private ?string $phone = null;

    #[ORM\Column]
    private bool $active = true;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }

    public function getUsername(): string { return $this->username; }

    /** Kullanıcı adı ASCII tutulur: Türkçe harfler sadeleştirilir (Çağrı → cagri), telefon klavyesinde yazım kolaylaşır. */
    public function setUsername(string $username): static
    {
        $this->username = strtolower(strtr(trim($username), self::TR_TO_ASCII));

        return $this;
    }

    public function getUserIdentifier(): string { return $this->username; }

    public function getFullName(): string { return $this->fullName; }
    public function setFullName(string $fullName): static { $this->fullName = trim($fullName); return $this; }

    public function getInitials(): string
    {
        $parts = preg_split('/\s+/', $this->fullName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $first = $parts[0] ?? $this->username;
        $last = count($parts) > 1 ? $parts[count($parts) - 1] : '';

        return self::trUpper(mb_substr($first, 0, 1).mb_substr($last, 0, 1));
    }

    /** Türkçe büyük harf: i → İ, ı → I (mb_strtoupper bunu dile göre yapmaz). */
    private static function trUpper(string $s): string
    {
        return mb_strtoupper(strtr($s, ['i' => 'İ', 'ı' => 'I']));
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = self::ROLE_USER;

        return array_values(array_unique($roles));
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): static { $this->roles = array_values(array_unique($roles)); return $this; }

    /** Formda tek seçimlik rol için: en yetkili rol. */
    public function getPrimaryRole(): string
    {
        foreach ([self::ROLE_ADMIN, self::ROLE_DEPO] as $role) {
            if (in_array($role, $this->roles, true)) {
                return $role;
            }
        }

        return self::ROLE_USER;
    }

    public function setPrimaryRole(string $role): static
    {
        $this->roles = self::ROLE_USER === $role ? [] : [$role];

        return $this;
    }

    public function getPrimaryRoleLabel(): string
    {
        return array_search($this->getPrimaryRole(), self::ROLE_CHOICES, true) ?: 'Çalışan';
    }

    public function isAdmin(): bool { return in_array(self::ROLE_ADMIN, $this->roles, true); }

    public function getPassword(): string { return $this->password; }
    public function setPassword(string $password): static { $this->password = $password; return $this; }

    public function getDepartment(): ?Department { return $this->department; }
    public function setDepartment(?Department $department): static { $this->department = $department; return $this; }

    public function getPhone(): ?string { return $this->phone; }
    public function setPhone(?string $phone): static { $this->phone = $phone; return $this; }

    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): static { $this->active = $active; return $this; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    public function getLastLoginAt(): ?\DateTimeImmutable { return $this->lastLoginAt; }
    public function setLastLoginAt(?\DateTimeImmutable $lastLoginAt): static { $this->lastLoginAt = $lastLoginAt; return $this; }

    /**
     * Her istekte oturumdaki kullanıcı veritabanındakiyle karşılaştırılır; false dönerse oturum kapanır.
     * Pasife alınan, şifresi ya da yetkisi değişen kullanıcı bir sonraki tıklamada çıkış yapmış olur.
     */
    public function isEqualTo(UserInterface $user): bool
    {
        if (!$user instanceof self || !$user->isActive()) {
            return false;
        }
        if ($this->getUserIdentifier() !== $user->getUserIdentifier()) {
            return false;
        }
        // Oturumdaki şifre __serialize ile crc32c özetine indirgenmiş olabilir.
        if ($this->password !== $user->password && hash('crc32c', $user->password) !== $this->password) {
            return false;
        }
        $mine = $this->getRoles();
        $theirs = $user->getRoles();
        sort($mine);
        sort($theirs);

        return $mine === $theirs;
    }

    /** Oturumda şifre hash'inin tamamı yerine özeti tutulur. */
    public function __serialize(): array
    {
        $data = (array) $this;
        $data["\0".self::class."\0password"] = hash('crc32c', $this->password);

        return $data;
    }

    #[\Deprecated]
    public function eraseCredentials(): void
    {
    }
}
