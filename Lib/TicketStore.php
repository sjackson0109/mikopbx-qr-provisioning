<?php

declare(strict_types=1);

namespace Modules\ModuleQRProvisioning\Lib;

use MikoPBX\Modules\Models\ModulesModelsBase;
use PDO;
use PDOStatement;
use Phalcon\Di\Di;

final class TicketStore
{
    public function __construct(private readonly PDO $db)
    {
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec('pragma busy_timeout = 4000');
    }

    public static function fromPbx(): self
    {
        $service = ModulesModelsBase::getConnectionServiceName('ModuleQRProvisioning');
        return new self(Di::getDefault()->getShared($service)->getInternalHandler());
    }

    public function serverDefaults(): array
    {
        $json = $this->query('select settings from m_ProvisioningSettings where id = ?', ['server'])->fetchColumn();
        return $json === false ? [] : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    public function saveServerDefaults(array $settings): void
    {
        $this->query(
            'insert into m_ProvisioningSettings (id, settings) values (?, ?)
             on conflict(id) do update set settings = excluded.settings',
            ['server', json_encode($settings, JSON_THROW_ON_ERROR)],
        );
    }

    public function create(array $ticket): void
    {
        // This also runs inside the employee tab's lookup transaction.
        $this->db->exec('savepoint replace_employee_qr');
        try {
            $this->query(
                'delete from m_ProvisioningTickets where employee = ? or expires <= ? or redeemed is not null or revoked is not null',
                [$ticket['employee'], $ticket['created']],
            );
            $this->query(
                'insert into m_ProvisioningTickets (id, owner, employee, binding, profile, mode, digest, options, created, expires)
                 values (:id, :owner, :employee, :binding, :profile, :mode, :digest, :options, :created, :expires)',
                $ticket,
            );
            $this->db->exec('release replace_employee_qr');
        } catch (\Throwable $error) {
            $this->db->exec('rollback to replace_employee_qr');
            $this->db->exec('release replace_employee_qr');
            throw $error;
        }
    }

    public function prune(int $now): void
    {
        $this->query(
            'delete from m_ProvisioningTickets where id not in (
                 select id from (
                     select id, row_number() over (partition by employee order by created desc, id desc) as position
                     from m_ProvisioningTickets where expires > ? and redeemed is null and revoked is null
                 ) where position = 1
             )',
            [$now],
        );
    }

    public function owned(string $id, string $owner): array
    {
        $ticket = $this->query('select * from m_ProvisioningTickets where id = ? and owner = ?', [$id, $owner])
            ->fetch(PDO::FETCH_ASSOC);
        if (!$ticket) {
            throw new ProvisioningError('request', 404);
        }
        return $ticket;
    }

    public function withEmployeeTabTicket(array $scope, callable $operation): array
    {
        // Serialize lookup and replacement so concurrent opens reuse one ticket.
        $this->db->exec('begin immediate');
        try {
            $previous = $this->query(
                "select * from m_ProvisioningTickets
                 where employee = ?
                   and revoked is null and redeemed is null and expires > ?
                 order by created desc, id desc limit 1",
                [$scope['employee'], $scope['created']],
            )->fetch(PDO::FETCH_ASSOC);
            $result = $operation($previous ?: null);
            $this->db->exec('commit');
            return $result;
        } catch (\Throwable $error) {
            $this->db->exec('rollback');
            throw $error;
        }
    }

    public function recent(string $employee, string $owner, int $now): array
    {
        return $this->query(
            'select id, employee, profile, mode, created, expires, redeemed, revoked from m_ProvisioningTickets
             where owner = ? and employee = ? and mode = ? and revoked is null and redeemed is null and expires > ?
             order by created desc, id desc limit 1',
            [$owner, $employee, 'token', $now],
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function revoke(string $id, string $owner, int $now): bool
    {
        return $this->query(
            'delete from m_ProvisioningTickets where id = ? and owner = ? and mode = ?
             and redeemed is null and revoked is null and expires > ?',
            [$id, $owner, 'token', $now],
        )->rowCount() === 1;
    }

    public function revokeAll(): void
    {
        $this->db->exec('delete from m_ProvisioningTickets');
    }

    public function redeem(#[\SensitiveParameter] string $token, string $profile, ?int $now, callable $payload): string
    {
        $digest = hash('sha256', $token);
        $ticket = $this->query(
            'select * from m_ProvisioningTickets where digest = ? and profile = ? and mode = ?',
            [$digest, $profile, 'token'],
        )->fetch(PDO::FETCH_ASSOC);

        if (!$ticket || self::state($ticket, $now ?? time()) !== 'active') {
            throw new ProvisioningError('enrollment', 404);
        }

        // Resolve the account before the compare-and-set. Only the winning request releases the payload.
        $body = $payload($ticket);
        $now ??= time();
        $changed = $this->query(
            'delete from m_ProvisioningTickets where id = ? and digest = ? and redeemed is null
             and revoked is null and expires > ?',
            [$ticket['id'], $digest, $now],
        )->rowCount();
        if ($changed !== 1) {
            throw new ProvisioningError('enrollment', 404);
        }
        return $body;
    }

    public function allow(string $address, int $now): bool
    {
        $minute = intdiv($now, 60);
        $this->query('delete from m_ProvisioningRate where bucket < ?', [$minute - 1]);
        $source = filter_var($address, FILTER_VALIDATE_IP) ? inet_pton($address) : '';
        $byIp = $this->hit('ip:' . hash('sha256', $source), $minute);
        return $byIp <= 30;
    }

    public function allowAccepted(int $now): bool
    {
        return $this->hit('global', intdiv($now, 60)) <= 300;
    }

    public static function state(array $ticket, int $now): string
    {
        return match (true) {
            $ticket['revoked'] !== null => 'revoked',
            $ticket['redeemed'] !== null => 'redeemed',
            (int) $ticket['expires'] <= $now => 'expired',
            default => 'active',
        };
    }

    private function hit(string $id, int $bucket): int
    {
        $statement = $this->query(
            'insert into m_ProvisioningRate (id, bucket, hits) values (?, ?, 1)
             on conflict(id) do update set bucket = excluded.bucket,
               hits = case when bucket = excluded.bucket then min(hits + 1, 301) else 1 end
             returning hits',
            [$id, $bucket],
        );
        $count = (int) $statement->fetchColumn();
        $statement->closeCursor();
        return $count;
    }

    private function query(string $sql, array $params): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        return $statement;
    }
}
