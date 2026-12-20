
<?php

class Registration
{
    private PDO $db;

    public function __construct()
    {
        $this->db = db();
    }

    private function getColumns(string $table): array
    {
        $allowedTables = [
            'registrations',
            'registration_participants',
            'participants',
            'trainings',
            'invoices'
        ];

        if (!in_array($table, $allowedTables, true)) {
            return [];
        }

        $stmt = $this->db->query("SHOW COLUMNS FROM `$table`");

        return array_column($stmt->fetchAll(), 'Field');
    }

    public function getAll(): array
    {
        $stmt = $this->db->query(
            "SELECT * FROM registrations ORDER BY id DESC"
        );

        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM registrations WHERE id = :id LIMIT 1"
        );

        $stmt->execute(['id' => $id]);

        $registration = $stmt->fetch();

        return $registration ?: null;
    }

    public function getTraining(array $registration): ?array
    {
        $registrationColumns = array_keys($registration);

        if (!in_array('training_id', $registrationColumns, true)) {
            return null;
        }

        $trainingId = (int) $registration['training_id'];

        if ($trainingId < 1) {
            return null;
        }

        $stmt = $this->db->prepare(
            "SELECT * FROM trainings WHERE id = :id LIMIT 1"
        );

        $stmt->execute(['id' => $trainingId]);

        $training = $stmt->fetch();

        return $training ?: null;
    }

    public function getParticipants(int $registrationId): array
    {
        $relationColumns = $this->getColumns('registration_participants');

        if (!in_array('registration_id', $relationColumns, true)) {
            return [];
        }

        $stmt = $this->db->prepare(
            "SELECT * FROM registration_participants
             WHERE registration_id = :registration_id"
        );

        $stmt->execute(['registration_id' => $registrationId]);

        $relations = $stmt->fetchAll();
        $participants = [];

        foreach ($relations as $relation) {
            $participant = null;

            if (
                isset($relation['participant_id']) &&
                in_array('participant_id', $relationColumns, true)
            ) {
                $participantStmt = $this->db->prepare(
                    "SELECT * FROM participants WHERE id = :id LIMIT 1"
                );

                $participantStmt->execute([
                    'id' => (int) $relation['participant_id']
                ]);

                $participant = $participantStmt->fetch() ?: null;
            }

            $participants[] = [
                'participant' => $participant,
                'registration_data' => $relation
            ];
        }

        return $participants;
    }

    public function getInvoice(int $registrationId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM invoices
             WHERE registration_id = :registration_id
             LIMIT 1"
        );

        $stmt->execute(['registration_id' => $registrationId]);

        $invoice = $stmt->fetch();

        return $invoice ?: null;
    }
}
