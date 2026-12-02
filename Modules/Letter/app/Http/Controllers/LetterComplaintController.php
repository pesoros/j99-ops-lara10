<?php

namespace Modules\Letter\app\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use App\Models\Complaint;
use App\Models\Bus;
use App\Models\Rest;
use App\Models\Fcm;

class LetterComplaintController extends Controller
{
    /** One row per complaint (newest first), not one per bus. */
    public function listComplaint(Request $request)
    {
        $closed = $request->query('status') === 'closed';
        $data['title'] = 'Surat keluhan';
        $data['closed'] = $closed;
        $data['list'] = Complaint::getComplaintList($closed);
        $data['buses'] = Bus::getBusList();
        $data['actions'] = Complaint::getActions()->whereIn('id', self::CLOSE_ACTIONS);

        return view('letter::complaint.index', $data);
    }

    /** Outcomes a complaint can be closed with: Diperbaiki, Diganti. */
    public const CLOSE_ACTIONS = [2, 3];

    /**
     * Closes one complaint without an SPK. A complaint on an active SPK is
     * left to that SPK, whose close sets done_by_workorder_uuid.
     */
    public function closeComplaint(Request $request, $uuid)
    {
        $request->validate([
            'action_status'      => ['required', 'integer', 'in:' . implode(',', self::CLOSE_ACTIONS)],
            'action_description' => ['required', 'string', 'min:5', 'max:200'],
        ], [
            'action_description.required' => 'Keterangan penutupan wajib diisi.',
            'action_description.min'       => 'Keterangan penutupan minimal 5 karakter.',
        ]);

        $workorderNumber = Complaint::getActiveWorkorderNumberForDamage($uuid);
        if ($workorderNumber !== false) {
            return back()->with('failed', 'Keluhan ini ada di SPK ' . $workorderNumber . '. Tutup melalui SPK tersebut.');
        }

        $closed = Complaint::closeWithoutWorkorder($uuid, [
            'action_status'      => (int) $request->action_status,
            'action_description' => trim($request->action_description),
            'closed_at'          => now(),
            'closed_by'          => auth()->user()->uuid,
        ]);

        if ($closed) {
            return back()->with('success', 'Keluhan ditutup tanpa SPK.');
        }

        return back()->with('failed', 'Keluhan tidak ditemukan atau sudah ditutup.');
    }

    public function addComplaintStore(Request $request)
    {
        $credentials = $request->validate([
            'bus_uuid'      => ['required', 'string'],
        ]);

        $validateDamage = Complaint::getValidateDamage($request->bus_uuid, $request->damage_scope);
        if (COUNT($validateDamage) > 0) {
            return back()->with('failed', 'Keluhan sudah ada!');   
        }

        $saveDamageData = [
            'uuid' => generateUuid(),
            'created_by' => auth()->user()->uuid,
            'bus_uuid' => $request->bus_uuid,
            'scope_uuid' =>  $request->damage_scope,
            'description' =>  $request->damage_detail,
            'is_closed' =>  0,
        ];
        
        $saveDamages = Complaint::saveDamages($saveDamageData);

        if ($saveDamages) {
            return back()->with('success', 'Keluhan tersimpan!');
        }

        return back()->with('failed', 'Keluhan gagal tersimpan!');   
    }

    public function detailComplaint($uuid)
    {
        $data['title'] = 'Detail Keluhan';
        $data['bus'] = Bus::getBus($uuid);
        $data['workorders'] = Complaint::getWorkorderActive($uuid);
        $data['damages'] = Complaint::getDamages($uuid);
        $data['partsscope'] = Complaint::getPartsScope();
        $data['actions'] = Complaint::getActions()->whereIn('id', self::CLOSE_ACTIONS);

        return view('letter::complaint.detail', $data);
    }

    public function createWorkorder(Request $request, $bus_uuid)
    {
        $workorderUuid = generateUuid();
        $workorderCount = Complaint::getWorkorderCount();
        $count = !isset($workorderCount->count) ? 1 : $workorderCount->count + 1;
        $workorderNumber = genrateLetterNumber('SPK',$count);

        $saveData = [
            'uuid' => $workorderUuid,
            'created_by' => auth()->user()->uuid,
            'numberid' => $workorderNumber,
            'count' => $count,
            'bus_uuid' => $bus_uuid,
        ];

        $saveDamagesData = [];
        foreach ($request->damages_select as $key => $value) {
            $saveDamagesData[] = [
                'uuid' => generateUuid(),
                'workorder_uuid' => $workorderUuid,
                'damage_uuid' =>  $value,
            ];
        }

        $notifTitle = 'Surat Perintah Kerja';
        $notifBody = $workorderNumber;
        $notifUrl = '/letter/workorder/show/detail/'.$workorderUuid;

        $rawPushNotif = [
            'topic' => env('MECHANIC_TOPIC'),
            'notification' => [
                'title' => $notifTitle,
                'body' => $notifBody,  
            ],
            'data' => [
                'title' => $notifTitle,
                'body' => $notifBody,  
                'url' => $notifUrl,
            ]
        ];

        $updateBusData['status'] = 0;

        $saveWorkorder = Complaint::saveWorkorder($saveData);
        $saveWorkorderDamages = Complaint::saveWorkorderDamages($saveDamagesData);
        // $sendNotif = Fcm::sendPushNotification($rawPushNotif);
        $updateBusStatus = Bus::updateBus($bus_uuid, $updateBusData);

        if ($saveWorkorder) {
            return back()->with('success', 'SPK berhasil dibuat!');
        }

        return back()->with('failed', 'SPK gagal dibuat!');   
    }
}
