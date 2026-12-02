<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class Complaint extends Model
{
    public function scopeGetDamagesCount($query, $bus_uuid)
    {
        $query = DB::table("ops_damages AS damage")
            ->selectRaw('count(damage.id) AS counter')
            ->where('damage.bus_uuid',$bus_uuid)
            ->where('damage.is_closed',0)
            ->first();

        return $query;
    }

    public function scopeSaveDamages($query, $data)
    {
        $query = DB::table("ops_damages")->insert($data);

        return $query;
    }

    public function scopeGetPartsScope($query)
    {
        $query = DB::table("ops_parts_scope AS partsscope")
            ->select('partsscope.*', 'partsarea.name AS scope_name', 'partsarea.code AS scope_code')
            ->join("ops_parts_area AS partsarea", "partsarea.uuid", "=", "partsscope.parts_area_uuid")
            ->orderBy('partsscope.id')
            ->get();

        return $query;
    }

    public function scopeGetDamages($query, $bus_uuid)
    {
        $query = DB::table("ops_damages AS damage")
            ->select(
                'damage.uuid',
                'damage.scope_uuid',
                'damage.description',
                'damage.action_status',
                'damage.action_description',
                'damage.created_at',
                'scope.name AS scopename',
                'scope.code AS scopecode',
                'area.code AS areacode',
                'wo.numberid',
                'area.name AS areaname',
            )
            ->join("ops_parts_scope AS scope", "scope.uuid", "=", "damage.scope_uuid")
            ->join("ops_parts_area AS area", "area.uuid", "=", "scope.parts_area_uuid")
            ->leftJoin("ops_workorder_damages AS wodam", "wodam.damage_uuid", "=", "damage.uuid")
            ->leftJoin('ops_workorder AS wo', function($leftJoin) {
                $leftJoin->on('wo.uuid', '=', 'wodam.workorder_uuid')
                    ->where('wo.status', '!=', 2);
            })
            ->where('damage.bus_uuid',$bus_uuid)
            ->where('damage.is_closed',0)
            ->orderBy('damage.created_at','ASC')
            ->get();

        return $query;
    }

    public function scopeGetDamagesByWorkorder($query, $workorder_uuid)
    {
        $query = DB::table("ops_damages AS damage")
            ->select(
                'damage.uuid',
                'damage.scope_uuid',
                'damage.description',
                'damage.action_status',
                'damage.action_description',
                'damage.created_at',
                'scope.name AS scopename',
                'scope.code AS scopecode',
                'area.code AS areacode',
                'area.name AS areaname',
                'damac.name AS action_name'
            )
            ->join("ops_parts_scope AS scope", "scope.uuid", "=", "damage.scope_uuid")
            ->join("ops_parts_area AS area", "area.uuid", "=", "scope.parts_area_uuid")
            ->join("ops_damages_action AS damac", "damac.id", "=", "damage.action_status")
            ->where('damage.done_by_workorder_uuid',$workorder_uuid)
            ->where('damage.is_closed','!=',0)
            ->orderBy('damage.created_at','ASC')
            ->get();

        return $query;
    }

    public function scopeRemoveDamages($query, $uuid)
    {
        $query = DB::table("ops_damages")
            ->where('uuid', $uuid)
            ->delete();

        return $query;
    }

    public function scopeSaveWorkorder($query, $data)
    {
        $query = DB::table("ops_workorder")->insert($data);

        return $query;
    }

    public function scopeSaveWorkorderDamages($query, $data)
    {
        $query = DB::table("ops_workorder_damages")->insert($data);

        return $query;
    }

    public function scopeGetWorkorderCount($query)
    {
        $query = DB::table("ops_workorder AS workorder")
            ->select('workorder.count')
            ->whereYear('workorder.created_at', Carbon::now()->year)
            ->whereMonth('workorder.created_at', Carbon::now()->month)
            ->orderby('workorder.count','DESC')
            ->first();

        return $query;
    }

    public function scopeGetWorkorderActive($query, $bus_uuid)
    {
        $query = DB::table("ops_workorder AS workorder")
            ->select('workorder.uuid','workorder.numberid')
            ->where('workorder.bus_uuid', $bus_uuid)
            ->where('status','!=',2)
            ->get();

        return $query;
    }

    public function scopeGetValidateDamage($query, $bus_uuid, $scope_uuid)
    {
        $query = DB::table("ops_damages AS damage")
            ->select('damage.uuid')
            ->where('damage.bus_uuid', $bus_uuid)
            ->where('damage.scope_uuid', $scope_uuid)
            ->where('is_closed', 0)
            ->get();

        return $query;
    }

    public function scopeCloseDamages($query, $bus_uuid, $workorder_uuid)
    {
        $data['is_closed'] = 1;
        $data['done_by_workorder_uuid'] = $workorder_uuid;
        // The status pair is grouped: an ungrouped orWhere closed every bus's
        // open "Diganti" damage and stamped it with this workorder.
        $query = DB::table("ops_damages")
            ->where('bus_uuid', $bus_uuid)
            ->where('is_closed', 0)
            ->whereIn('action_status', [2, 3])
            ->update($data);

        return $query;
    }

    /** Every complaint as its own row, newest first; open ones unless $closed. */
    public function scopeGetComplaintList($query, bool $closed = false)
    {
        return DB::table("ops_damages AS damage")
            ->select(
                'damage.uuid',
                'damage.bus_uuid',
                'damage.description',
                'damage.action_status',
                'damage.action_description',
                'damage.is_closed',
                'damage.created_at',
                'damage.closed_at',
                'damage.done_by_workorder_uuid',
                'bus.name AS bus_name',
                'bus.registration_number AS bus_plate',
                'scope.name AS scopename',
                'scope.code AS scopecode',
                'area.name AS areaname',
                'area.code AS areacode',
                'damac.name AS action_name',
                'closer.name AS closed_by_name',
                DB::raw('(SELECT wo.numberid FROM ops_workorder_damages wodam JOIN ops_workorder wo ON wo.uuid = wodam.workorder_uuid
                    WHERE wodam.damage_uuid = damage.uuid AND wo.status != 2 ORDER BY wo.id DESC LIMIT 1) AS numberid'),
                DB::raw('(SELECT wo.numberid FROM ops_workorder wo WHERE wo.uuid = damage.done_by_workorder_uuid) AS done_numberid')
            )
            ->leftJoin("v2_bus AS bus", "bus.uuid", "=", "damage.bus_uuid")
            ->leftJoin("ops_parts_scope AS scope", "scope.uuid", "=", "damage.scope_uuid")
            ->leftJoin("ops_parts_area AS area", "area.uuid", "=", "scope.parts_area_uuid")
            ->leftJoin("ops_damages_action AS damac", "damac.id", "=", "damage.action_status")
            ->leftJoin("v2_users AS closer", "closer.uuid", "=", "damage.closed_by")
            ->where('damage.is_closed', $closed ? 1 : 0)
            ->orderBy('damage.created_at', 'DESC')
            ->when($closed, fn ($q) => $q->limit(500))
            ->get();
    }

    /**
     * Number of the active (not finished) SPK a complaint is on, or false.
     * Never null: a scope that returns null hands back the query builder,
     * which is truthy and would read as "on an SPK".
     */
    public function scopeGetActiveWorkorderNumberForDamage($query, $damage_uuid)
    {
        return DB::table("ops_workorder_damages AS wodam")
            ->join("ops_workorder AS wo", "wo.uuid", "=", "wodam.workorder_uuid")
            ->where('wodam.damage_uuid', $damage_uuid)
            ->where('wo.status', '!=', 2)
            ->value('wo.numberid') ?? false;
    }

    public function scopeGetActions($query)
    {
        return DB::table("ops_damages_action")->orderBy('id')->get();
    }

    /**
     * Closes one open complaint with no workorder. Only an open row is
     * touched, so a double submit or a row closed by its SPK is left alone.
     */
    public function scopeCloseWithoutWorkorder($query, $uuid, array $data)
    {
        return DB::table("ops_damages")
            ->where('uuid', $uuid)
            ->where('is_closed', 0)
            ->update($data + ['is_closed' => 1]);
    }
}
