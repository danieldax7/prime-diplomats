
<?php

/**
 * PRIME DIPLOMATS
 * Admin Model
 */

class Admin
{
    private PDO $db;

    public function __construct()
    {
        $this->db = db();
    }

    /**
     * Find administrator by email.
     */
    public function findByEmail(string $email): ?array
    {
        $sql = "
            SELECT
                id,
                full_name AS name,
                email,
                password_hash,
                role,
                status
            FROM admins
            WHERE email = :email
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);

        $stmt->execute([
            'email' => strtolower(trim($email))
        ]);

        $admin = $stmt->fetch();

        return $admin ?: null;
    }

    /**
     * Find administrator by ID.
     */
    public function findById(int $id): ?array
    {
        $sql = "
            SELECT
                id,
                full_name AS name,
                email,
                role,
                status
            FROM admins
            WHERE id = :id
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $id]);

        $admin = $stmt->fetch();

        return $admin ?: null;
    }
}
