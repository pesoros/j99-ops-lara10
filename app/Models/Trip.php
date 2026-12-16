<?php

namespace App\Models;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Trip extends Model
{
    public function scopeGetManifestList($query)
    {
        $query = DB::table('manifest as manif')
            ->select(
                'manif.id',
                'manif.uuid',
                'manif.status',
                'manif.email_assign',
                'manif.trip_date',
                'manif.trip_assign',
                'tr.trip_title',
                'freg.reg_no as fleetname',
                'bus.name as busname',
            )
            ->leftJoin('trip_assign as tras', 'manif.trip_assign', 'tras.id')
            ->leftJoin('trip as tr', 'tras.trip', 'tr.trip_id')
            ->leftJoin("fleet_registration as freg", function ($join) {
                // manif.fleet is varchar: legacy rows hold a numeric fleet_registration.id,
                // newer rows hold a v2_bus uuid. Without this guard MySQL coerces the uuid
                // to its leading digits and matches the wrong fleet_registration row.
                $join->on("freg.id", "=", "manif.fleet")
                    ->whereRaw("manif.fleet REGEXP '^[0-9]+$'");
            })
            ->leftJoin("v2_bus as bus", "bus.uuid", "=", "manif.fleet")
            ->orderBy('manif.id', 'desc')
            ->take(300)
            ->get();

        return $query;
    }

    public function scopeGetManifest($query, $id)
    {
        $query = DB::table('manifest as manif')
            ->select(
                'manif.id',
                'manif.uuid',
                'manif.status',
                'manif.trip_assign',
                'manif.trip_date',
                'trip.trip_title',
                'emp1.first_name', 
                'emp1.first_name as driver1_name', 
                'emp1.second_name as driver1_lastname', 
                'emp2.first_name as driver2_name', 
                'emp2.second_name as driver2_lastname',
                'emp3.first_name as codriver_name', 
                'emp3.second_name as codriver_lastname',
                'freg.reg_no as fleetname',
                'bus.name as busname',
                'tras.allowance',
            )
            ->join('trip_assign as tras', 'tras.id', 'manif.trip_assign')
            ->join("trip", "trip.trip_id", "=", "tras.trip")
            ->leftJoin("ops_roadwarrant as rw", "manif.uuid", "=", "rw.manifest_uuid")
            ->leftJoin("employee_history as emp1", "emp1.id", "=", "rw.driver_1")
            ->leftJoin("employee_history as emp2", "emp2.id", "=", "rw.driver_2")
            ->leftJoin("employee_history as emp3", "emp3.id", "=", "rw.codriver")
            ->leftJoin("fleet_registration as freg", function ($join) {
                // manif.fleet is varchar: legacy rows hold a numeric fleet_registration.id,
                // newer rows hold a v2_bus uuid. Without this guard MySQL coerces the uuid
                // to its leading digits and matches the wrong fleet_registration row.
                $join->on("freg.id", "=", "manif.fleet")
                    ->whereRaw("manif.fleet REGEXP '^[0-9]+$'");
            })
            ->leftJoin("v2_bus as bus", "bus.uuid", "=", "manif.fleet")
            ->where('manif.id', $id)
            ->first();

        return $query;
    }

    public static function getPassengerList($tripAssign, $booking_date)
    {
        [$dateFilter, $dateBindings] = self::passengerDateFilter($booking_date);

        // Prefer a successful send when reminder timestamps tie to avoid suggesting a resend.
        $query = "
            WITH passengers AS (
                SELECT
                    tps.name,
                    tps.ticket_number,
                    tbook.booking_date,
                    tbook.price,
                    tbook.adult,
                    tps.seat_number,
                    tps.phone,
                    tps.food_served,
                    tbook.pickup_trip_location,
                    tbook.drop_trip_location,
                    tbookhead.booking_code,
                    tbookhead.created_at,
                    tbookhead.note AS note,
                    tpoint.dep_time,
                    tpoint.arr_time,
                    ftype.type AS class,
                    resto.food_name,
                    paymentreg.payment_channel_code AS channel,
                    arrival_loc.ttpg_id
                FROM trip_assign AS tras
                JOIN tkt_booking AS tbook
                    ON tbook.tras_id = tras.id
                JOIN tkt_booking_head AS tbookhead
                    ON tbookhead.booking_code = tbook.booking_code
                JOIN tkt_passenger_pcs AS tps
                    ON tps.booking_id = tbook.id_no
                JOIN fleet_type AS ftype
                    ON ftype.id = tps.fleet_type
                LEFT JOIN trip_point AS tpoint
                    ON tpoint.trip_assign_id = tras.id
                    AND tpoint.dep_point = tbook.pickup_trip_location
                    AND tpoint.arr_point = tbook.drop_trip_location
                LEFT JOIN resto_menu AS resto
                    ON resto.id = tps.food
                LEFT JOIN payment_registration AS paymentreg
                    ON paymentreg.booking_code = tbookhead.booking_code
                LEFT JOIN trip_location AS arrival_loc
                    ON arrival_loc.name = tbook.drop_trip_location

                WHERE tbookhead.payment_status = 1
                AND tps.cancel = 0
                AND tbook.tras_id = :tripAssign
                AND {$dateFilter}
                GROUP BY tps.ticket_number
            ),
            ranked_reminders AS (
                SELECT
                    passengers.ticket_number,
                    reminder.is_succeed,
                    reminder.created_at,
                    ROW_NUMBER() OVER (
                        PARTITION BY passengers.ticket_number
                        ORDER BY reminder.created_at DESC, reminder.is_succeed DESC
                    ) AS reminder_rank
                FROM passengers
                JOIN tkt_reminder AS reminder
                    ON reminder.ticket_number = passengers.ticket_number
                WHERE reminder.created_at IS NOT NULL
            )
            SELECT
                passengers.*,
                rem.is_succeed AS reminderSucceed,
                rem.created_at AS reminder_created_at
            FROM passengers
            LEFT JOIN ranked_reminders AS rem
                ON rem.ticket_number = passengers.ticket_number
                AND rem.reminder_rank = 1
            ORDER BY passengers.seat_number ASC
        ";

        return collect(DB::select($query, [
            'tripAssign' => $tripAssign,
        ] + $dateBindings));
    }

    public static function getPassengerListCad($date, $trip_id_no, $tras_id_1, $tras_id_2)
    {
        [$dateFilter, $dateBindings] = self::passengerDateFilter($date, 'tb.booking_date');

        // Same reminder rule as getPassengerList(): rank only this manifest's tickets.
        $query = "
            WITH passengers AS (
            SELECT tpp.name, tb.booking_code, tb.booking_date, tpp.ticket_number, tpp.seat_number, tpp.phone, rmen.food_name,
            IF(tpp.price > 0, tpp.price, (tb.price / tb.adult)) as price,
            IF(tpp.baggage = 1, 'Bawa', 'Tidak Bawa') as baggage,
            IF(cst.status_name IS NULL, 'Menunggu', cst.status_name) as checkin_status,
            ftp.type as class, tb.pickup_trip_location, tpoint.dep_time, tb.drop_trip_location, tpoint.arr_time
            FROM tkt_booking AS tb
            JOIN tkt_passenger_pcs tpp ON tpp.booking_id = tb.id_no
            JOIN tkt_booking_head tbh ON tb.booking_code = tbh.booking_code
            JOIN trip_assign tras ON tb.tras_id = tras.id
            JOIN fleet_type ftp ON ftp.id = tpp.fleet_type
            LEFT JOIN manifest mn ON mn.id = tb.tras_id
            LEFT JOIN trip_point tpoint ON tpoint.trip_assign_id = tras.id AND tpoint.dep_point = tb.pickup_trip_location AND tpoint.arr_point = tb.drop_trip_location
            LEFT JOIN resto_menu rmen ON tpp.food = rmen.id
            LEFT JOIN checkin cn ON tpp.ticket_number = cn.ticket_number
            LEFT JOIN checkin_status cst ON cn.status = cst.id
            WHERE {$dateFilter}
            AND tb.trip_id_no = :trip_id_no
            AND (tb.tras_id = :tras_id_1 OR tb.tras_id = :tras_id_2)
            AND tbh.payment_status = 1
            AND tpp.cancel = 0
            GROUP BY tpp.ticket_number
            ),
            ranked_reminders AS (
                SELECT
                    passengers.ticket_number,
                    reminder.is_succeed,
                    reminder.created_at,
                    ROW_NUMBER() OVER (
                        PARTITION BY passengers.ticket_number
                        ORDER BY reminder.created_at DESC, reminder.is_succeed DESC
                    ) AS reminder_rank
                FROM passengers
                JOIN tkt_reminder AS reminder
                    ON reminder.ticket_number = passengers.ticket_number
                WHERE reminder.created_at IS NOT NULL
            )
            SELECT
                passengers.*,
                rem.is_succeed AS reminderSucceed,
                rem.created_at AS reminder_created_at
            FROM passengers
            LEFT JOIN ranked_reminders AS rem
                ON rem.ticket_number = passengers.ticket_number
                AND rem.reminder_rank = 1
            ORDER BY passengers.seat_number ASC
        ";

        return collect(DB::select($query, [
            'trip_id_no' => $trip_id_no,
            'tras_id_1'  => $tras_id_1,
            'tras_id_2'  => $tras_id_2,
        ] + $dateBindings));
    }

    private static function passengerDateFilter($date, string $column = 'tbook.booking_date'): array
    {
        if (is_string($date) && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $date) && $date < '9999-12-31') {
            $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
            if ($day !== false && $day->format('Y-m-d') === $date) {
                return [
                    "{$column} >= :booking_start AND {$column} < :booking_end",
                    [
                        'booking_start' => $day->format('Y-m-d H:i:s'),
                        'booking_end' => $day->modify('+1 day')->format('Y-m-d H:i:s'),
                    ],
                ];
            }
        }

        return ["DATE({$column}) = :booking_date", ['booking_date' => $date]];
    }

    public function scopeGetExpensesList($query, $id)
    {
        $query = DB::table('manifest as manif')
            ->select(
                'expense.*',
                'tras.allowance'
            )
            ->join('trip_assign as tras', 'tras.id', '=', 'manif.trip_assign')
            ->join('ops_roadwarrant as roadwarrant', 'roadwarrant.manifest_uuid', '=', 'manif.uuid')
            ->join('trip_expenses as expense', 'expense.roadwarrant_uuid', '=', 'roadwarrant.uuid')
            ->where('manif.id',$id)
            ->orderBy('expense.id', 'ASC')
            ->get();

        return $query;
    }

    public function scopeUpdateManifest($query, $id, $data)
    {
        $query = DB::table("manifest")
            ->where('id',$id)
            ->update($data);

        return $query;
    }

    public function scopeGetExpense($query, $id)
    {
        $query = DB::table("trip_expenses")
            ->where('id',$id)
            ->first();

        return $query;
    }

    public function scopeUpdateExpense($query, $id, $data)
    {
        $query = DB::table("trip_expenses")
            ->where('id',$id)
            ->update($data);

        return $query;
    }

    public function scopeGetPoint($query, $id)
    {
        $query = DB::table("trip_point")
            ->where('trip_assign_id',$id)
            ->groupBy('dep_point')
            ->get();

        return $query;
    }
}
