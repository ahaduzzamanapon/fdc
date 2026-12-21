<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateProducerRequest;
use App\Http\Requests\UpdateProducerRequest;
use App\Http\Controllers\AppBaseController;
use App\Mail\NotificationMail;
use App\Models\Package;
use App\Models\Producer;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\FilmApplication as Film;
use App\Models\ProducerBalance;
use App\Models\RealityApplication;
use App\Models\DocufilmApplication;
use App\Models\DramaApplication;
use App\Models\ApprovalFlowMaster;
use App\Models\ApprovalFlowSteps;
use App\Models\ApprovalRequests;
use App\Models\ApprovalLogs;
use Illuminate\Http\Request;
use Flash;
use Illuminate\Support\Facades\Mail;
use Response;
use Auth;
use DateTime;
use DateTimeZone;
use App\Models\Booking;
use App\Models\BookingDetail;
use App\Models\Shift;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\Crypt;

class ProducerController extends AppBaseController
{
    /**
     * Display a listing of the Producer.
     *
     * @param Request $request
     *
     * @return Response
     */
    public function index(Request $request)
    {


        /** @var Producer $producers */
        $producers = Producer::all();

        return view('producers.index')->with('producers', $producers);
    }

    /**
     * Show the form for creating a new Producer.
     *
     * @return Response
     */
    public function create()
    {
        return view('producers.create');
    }

    /**
     * Store a newly created Producer in storage.
     *
     * @param CreateProducerRequest $request
     *
     * @return Response
     */
    public function store(CreateProducerRequest $request)
    {
        $input = $request->all();

        $input_file = [
            'bank_attachment',
            'tin_attachment',
            'vat_attachment',
            'trade_license_attachment',
            'nominee_photo',
            'partnership_agreement',
            'ltd_company_agreement',
            'somobay_agreement',
            'other_attachment',
        ];
        foreach ($input_file as $file_name) {
            if ($request->hasFile($file_name)) {
                $file = $request->file($file_name);
                $folder = 'producers_file/' . $file_name;
                $customName = 'producers_file-' . $file_name . '-' . time();
                $input[$file_name] = uploadFile($file, $folder, $customName);
            } else {
                unset($input[$file_name]);
            }
        }


        if ($request->has('password')) {
            $input['password'] = bcrypt($request->password);
        } else {
            $input['password'] = bcrypt('12345678');
        }

        $input['status'] = 'inactive';
        $input['username'] = $input['phone_number'];

        /** @var Producer $producer */
        $producer = Producer::create($input);

        Flash::success('Producer saved successfully.');

        return redirect(route('producers.index'));
    }

    public function producers_register(Request $request)
    {
        $request->validate([
            'phone_number' => 'required|numeric|unique:producers,phone_number',
            'email' => 'required|email|unique:producers,email',
            'owners_name' => 'required|string',
            'owners_nid' => 'required|string',
            'organization_name' => 'required|string',
        ]);

        $input = $request->all();

        // Handle single file uploads
        $input_file = [
            'bank_attachment',
            'tin_attachment',
            'vat_attachment',
            'trade_license_attachment',
            'nominee_photo',
        ];

        foreach ($input_file as $file_name) {
            if ($request->hasFile($file_name)) {
                $file = $request->file($file_name);
                $folder = 'producers_file/' . $file_name;
                $customName = 'producers_file-' . $file_name . '-' . time();
                $input[$file_name] = uploadFile($file, $folder, $customName);
            } else {
                unset($input[$file_name]);
            }
        }

        // Handle multiple file-name pairs as JSON and store in a single string column
        $multi_file_fields = [
            'partnership' => 'partnership_attachment',
            'ltd_company' => 'ltd_company_attachment',
            'somobay' => 'somobay_attachment',
            'other' => 'other_attachment',
        ];

        foreach ($multi_file_fields as $field => $fileField) {
            $nameInput = $request->input($field . '_name', []);
            $fileInput = $request->file($fileField, []);
            $combinedData = [];

            foreach ($nameInput as $index => $name) {
                if (!empty($name) && isset($fileInput[$index])) {
                    $file = $fileInput[$index];
                    $folder = 'producers_file/' . $fileField;
                    $customName = $field . '-' . $index . '-' . time();
                    $filePath = uploadFile($file, $folder, $customName);
                    $combinedData[] = [
                        'name' => $name,
                        'file' => $filePath,
                    ];
                }
            }

            // Save as JSON string into corresponding single column
            $columnName = $field . '_agreement'; // e.g. partnership_agreement
            $input[$columnName] = json_encode($combinedData); // Store as JSON string
        }

        // Handle password
        $input['password'] = bcrypt($request->input('password', '12345678'));
        $input['status'] = 'inactive';
        $input['username'] = $input['phone_number'];
        $input['other_attachment'] = $input['other_agreement'];
        unset(
            $input['partnership_name'],
            $input['ltd_company_name'],
            $input['somobay_name'],
            $input['other_name'],
            $input['partnership_attachment'],
            $input['ltd_company_attachment'],
            $input['somobay_attachment'],
            $input['other_agreement']
        );

        // Save producer
        $producer = Producer::create($input);

        /* =========================
        🔥 QR CODE GENERATION
        ========================= */
        $verifyUrl = route('certificate.verify', $producer->id);

        $qrDir = public_path('qrcodes');
        if (!is_dir($qrDir)) {
            mkdir($qrDir, 0755, true);
        }

        $qrFile = $qrDir . '/producer_' . $producer->id . '.png';

        /* ✅ endroid/qr-code 6.0.x – CORRECT WAY */
        $builder = new Builder(
            writer: new PngWriter(),
            data: $verifyUrl,
            size: 300,
            margin: 10
        );

        $result = $builder->build();
        $result->saveToFile($qrFile);

        $producer->update([
            'qr_code' => 'qrcodes/producer_' . $producer->id . '.png'
        ]);
        /* =========================
        🔥 QR CODE GENERATION
        ========================= */

        $role_id = 18;  // citizen role id from role table // default 18 set
        $flow = ApprovalFlowMaster::where('name', 'like', '%Registration Flow%')->first();
        $step = ApprovalFlowSteps::where('from_role_id', $role_id)->where('flow_id', $flow->id)->first();

        $datass = array(
            'flow_id' => $flow->id,
            'request_type' => $flow->name,
            'application_id' => $producer->id,
            'prev_role_id' => $role_id,
            'current_role_id' => $step->to_role_id,
            'next_role_id' => $step->to_role_id,
            'status' => 'on process',
            'created_by' => $producer->id,
            'updated_by' => $producer->id,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        );
        $insert = ApprovalRequests::create($datass);

        Flash::success('Producer registered successfully.');
        return redirect(route('login.custom', 'citizen'));

    }


    /**
     * Display the specified Producer.
     *
     * @param int $id
     *
     * @return Response
     */
    public function show($id)
    {
        /** @var Producer $producer */
        $producer = Producer::find($id);

        if (empty($producer)) {
            Flash::error('Producer not found');

            return redirect(route('producers.index'));
        }

        return view('producers.show')->with('producer', $producer);
    }

    public function profile_edit($id)
    {
        /** @var Producer $producer */
        $producer = Producer::find($id);
        if (empty($producer)) {
            Flash::error('Producer not found');

            return redirect(route('producers.index'));
        }

        return view('producers.edit')->with('producer', $producer);
    }

    public function update_profile($id, UpdateProducerRequest $request)
    {
        /** @var Producer $producer */
        $producer = Producer::find($id);
        $input = $request->all();

        if (empty($producer)) {
            Flash::error('Producer not found');
            return redirect(route('producers.index'));
        }

        $input_file = [
            'bank_attachment',
            'tin_attachment',
            'vat_attachment',
            'trade_license_attachment',
            'nominee_photo',
            'partnership_agreement',
            'ltd_company_agreement',
            'somobay_agreement',
            'other_attachment',
        ];
        foreach ($input_file as $file_name) {
            if ($request->hasFile($file_name)) {
                $file = $request->file($file_name);
                $folder = 'producers_file/' . $file_name;
                $customName = 'producers_file-' . $file_name . '-' . time();
                $input[$file_name] = uploadFile($file, $folder, $customName);
            } else {
                unset($input[$file_name]);
            }
        }



        if ($request->has('password') && !empty($request->password) && $request->password != '') {
            $input['password'] = bcrypt($request->password);
        } else {
            unset($input['password']);
        }

        $input['username'] = $input['phone_number'];

        $producer->fill($input);
        $producer->save();

        Flash::success('Producer updated successfully.');

        if (Auth::guard('producer')->check()) {
            return redirect(route('profile.index'));
        }
        return redirect(route('producers.index'));
    }

    /**
     * Show the form for editing the specified Producer.
     *
     * @param int $id
     *
     * @return Response
     */
    public function edit($id)
    {
        /** @var Producer $producer */
        $producer = Producer::find($id);
        if (empty($producer)) {
            Flash::error('Producer not found');

            return redirect(route('producers.index'));
        }

        return view('producers.edit')->with('producer', $producer);
    }

    /**
     * Update the specified Producer in storage.
     *
     * @param int $id
     * @param UpdateProducerRequest $request
     *
     * @return Response
     */
    public function update($id, UpdateProducerRequest $request)
    {
        /** @var Producer $producer */
        $producer = Producer::find($id);

        if (empty($producer)) {
            Flash::error('Producer not found');

            return redirect(route('producers.index'));
        }

        $input = $request->all();

        $input_file = [
            'bank_attachment',
            'tin_attachment',
            'vat_attachment',
            'trade_license_attachment',
            'nominee_photo',
            'partnership_agreement',
            'ltd_company_agreement',
            'somobay_agreement',
            'other_attachment',
        ];
        foreach ($input_file as $file_name) {
            if ($request->hasFile($file_name)) {
                $file = $request->file($file_name);
                $folder = 'producers_file/' . $file_name;
                $customName = 'producers_file-' . $file_name . '-' . time();
                $input[$file_name] = uploadFile($file, $folder, $customName);
            } else {
                unset($input[$file_name]);
            }
        }



        if ($request->has('password') && !empty($request->password) && $request->password != '') {
            $input['password'] = bcrypt($request->password);
        } else {
            unset($input['password']);
        }

        $input['username'] = $input['phone_number'];

        $producer->fill($input);
        $producer->save();

        Flash::success('Producer updated successfully.');

        if (Auth::guard('producer')->check()) {
            return redirect(route('profile.index'));
        }
        return redirect(route('producers.index'));
    }

    /**
     * Remove the specified Producer from storage.
     *
     * @param int $id
     *
     * @throws \Exception
     *
     * @return Response
     */
    public function destroy($id)
    {
        /** @var Producer $producer */
        $producer = Producer::find($id);

        if (empty($producer)) {
            Flash::error('Producer not found');

            return redirect(route('producers.index'));
        }

        $producer->delete();

        Flash::success('Producer deleted successfully.');

        return redirect(route('producers.index'));
    }

    // public function producers_login(Request $request)
    // {
    //     $username = $request->username;
    //     $password = $request->password;
    //     Auth::guard('producer')->attempt([
    //         'username' => $username,
    //         'password' => $password,
    //         'reg_status' => 'verified',
    //     ]);

    //     if (Auth::guard('producer')->check()) {
    //         return redirect(url('producer/dashboard'));
    //     } else {
    //         Flash::error('Login Failed! Please check your credentials and registration status.');
    //         // return redirect(url('/login'));
    //         return redirect(url(route('login.custom', 'citizen')))->with('error', 'Login Failed');
    //     }
    // }
    public function producers_login(Request $request)
    {
        $attempt = Auth::guard('producer')->attempt([
            'username' => $request->username,
            'password' => $request->password,
            'reg_status' => 'verified',
        ]);

        if ($attempt) {
            return redirect()->route('producer.dashboard');
        }

        return redirect()->route('login.custom', 'citizen')
            ->with('error', 'Login Failed! Please check your credentials and registration status.');
    }

    public function logout()
    {
        Auth::guard('producer')->logout();
        return redirect('/login');
    }

    // Download Certificate
    public function download_certificatessssss()
    {
        if (!Auth::guard('producer')->check()) {
            return redirect('/login')->with('error', 'First login');
        }

        $producer = Auth::guard('producer')->user();

        // Convert background image to base64
        $path = public_path('images/certificate/real.jpeg');
        $type = pathinfo($path, PATHINFO_EXTENSION);
        $data = file_get_contents($path);
        $base64 = 'data:image/' . $type . ';base64,' . base64_encode($data);

        // Pass $base64 to Blade
        // return view('producers.mainView.download_certificate', compact('producer', 'base64'))->render();
        $html = view('producers.mainView.download_certificate', compact('producer', 'base64'))->render();

        // Dompdf
        $dompdf = new Dompdf();
        $dompdf->set_option('isRemoteEnabled', true);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return response($dompdf->output())
            ->header('Content-Type', 'application/pdf')
            ->header(
                'Content-Disposition',
                'inline; filename="certificate_' . $producer->id . '.pdf"'
            );
    }

    public function download_certificate()
    {
        if (!Auth::guard('producer')->check()) {
            return redirect('/login')->with('error', 'First login');
        }
        $producer = Auth::guard('producer')->user();

        // $mpdf = new \Mpdf\Mpdf([
        //     'format' => 'A4',
        //     'margin_left' => 0,
        //     'margin_right' => 0,
        //     'margin_top' => 0,
        //     'margin_bottom' => 0,
        // ]);
        $mpdf = new \Mpdf\Mpdf([
            'format' => 'A4',
            'margin_left' => 0,
            'margin_right' => 0,
            'margin_top' => 0,
            'margin_bottom' => 0,

            'default_font' => 'nikosh',
            'fontDir' => array_merge(
                (new \Mpdf\Config\ConfigVariables())->getDefaults()['fontDir'],
                [public_path('fonts')]
            ),
            'fontdata' => array_merge(
                (new \Mpdf\Config\FontVariables())->getDefaults()['fontdata'],
                [
                    'nikosh' => [
                        'R' => 'Nikosh.ttf',
                        'useOTL' => 0xFF,   // 🔥 IMPORTANT for Bangla shaping
                    ],
                ]
            ),
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
        ]);

        /* 🔥 HTML (NO QR HERE) */
        $html = view('producers.mainView.download_certificate', compact('producer'))->render();
        $mpdf->WriteHTML($html);

        /* 🔥 QR CODE – REGENERATE IF MISSING */
        if (empty($producer->qr_code) || !file_exists(public_path($producer->qr_code)) || is_dir(public_path($producer->qr_code))) {
            $verifyUrl = route('certificate.verify', $producer->id);
            $qrDir = public_path('qrcodes');
            if (!is_dir($qrDir)) {
                mkdir($qrDir, 0755, true);
            }
            $qrPath = 'qrcodes/producer_' . $producer->id . '.png';
            $qrFile = public_path($qrPath);

            $builder = new Builder(
                writer: new PngWriter(),
                data: $verifyUrl,
                size: 300,
                margin: 10
            );
            $result = $builder->build();
            $result->saveToFile($qrFile);

            $producer->update(['qr_code' => $qrPath]);
        }

        /* 🔥 QR CODE – DIRECT PDF CANVAS */
        $qrFullPath = public_path($producer->qr_code);
        if (!empty($producer->qr_code) && file_exists($qrFullPath) && !is_dir($qrFullPath)) {
            $mpdf->Image(
                $qrFullPath, // file path
                90,   // X (mm)
                252,  // Y (mm)
                30,   // Width (mm)
                30    // Height (mm)
            );
        }
        return $mpdf->Output($producer->id . '_certificate.pdf', 'I');
    }

    // Producer Registration Application list
    public function registration_list($types)
    {
        $producers = Producer::where('reg_status', $types)->get();
        return view('producers.registration.registration_list', compact('producers', 'types'));
    }

    // Producer Registration Application list
    public function registration_forward($id)
    {
        $producer = Producer::find($id);
        return view('producers.registration.registration_forward', compact('producer'));
    }


    public function registration_forward_st(Request $request)
    {
        ## Request validation
        $request->validate([
            'reg_id' => 'required|integer|exists:producers,id',
            'reg_status' => 'required|string',
            'log_remarks' => 'nullable|string',
        ]);

        ## Check data in producers table
        $producer = Producer::find($request->reg_id);

        ## Get data from approval_requests table based on application_id (Here application_id = producers table -> id)
        $steps = ApprovalRequests::where('application_id', $producer->id)->firstOrFail();

        ## Fixed the data for update
        $current_role_id = $steps->current_role_id;
        $status = $request->reg_status;
        $prev_role_id = $steps->prev_role_id;
        $next_role_id = $steps->next_role_id;

        ## Don't know why is this used
        if (empty(Auth::user())) {
            $users = Auth::guard('producer')->user();
            $user_id = $users->id;
            $user_role = $users->group_id;
        } else {
            $users = Auth::user();
            $user_id = $users->id;
            $user_role = $users->user_role;
        }

        \DB::beginTransaction();

        try {
            ## Update producers table
            Producer::where('id', $request->reg_id)->update([
                'reg_status' => $status,
                'updated_by' => $user_id,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            ## Update approval_requests table
            ApprovalRequests::where('id', $steps->id)->update([
                'prev_role_id' => $prev_role_id,
                'current_role_id' => $current_role_id,
                'next_role_id' => $next_role_id,
                'status' => $status,
                'updated_by' => $user_id,
            ]);

            ## Insert into approval_logs table
            ApprovalLogs::create([
                'request_id' => $request->reg_id,
                'request_type' => $steps->request_type,
                'flow_id' => $steps->flow_id,
                'action_by' => $user_id,
                'action_role_id' => $user_role,
                'next_role_id' => $current_role_id,
                'status' => $status,
                'remarks' => $request->log_remarks,
            ]);

            \DB::commit();

            ## Send mail
            $mailData = [
                'name' => $producer->name,
                'message' => "Your registration has been {$status}."
            ];

            try {
                Mail::to($producer->email)->queue(new NotificationMail([
                    'type' => 'registration_approval',
                    'subject' => 'আপনার নিবন্ধি অনুমোদিত হয়েছে',
                    'producer_name' => $producer->owners_name,
                    'status' => $status,
                ]));
            } catch (\Throwable $e) {
                \Log::error('Mail failed', ['error' => $e->getMessage()]);
            }

            if ($status == 'verified') {
                Flash::success('Registration forwarded successfully.');
                return redirect()->route('producer.registration_list', ['types' => 'verified']);
            }

            if ($status == 'rejected') {
                Flash::success('Registration rejected successfully.');
                return redirect()->route('producer.registration_list', ['types' => 'rejected']);
            }
        } catch (\Throwable $e) {
            \DB::rollBack();
            \Log::error('Operation Fail', [
                'error' => $e->getMessage()
            ]);

            Flash::error('Update failed. Please try again later.');
            return redirect()->route('producer.registration_list', ['types' => 'pending']);
        }
    }


    // Producer Dashboard
    public function dashboard()
    {
        // dd(Auth::guard('producer')->user());
        if (!Auth::guard('producer')->check()) {
            Flash::error('First Login');
            return redirect(url('/login'));
        }
        $producer_id = Auth::guard('producer')->user()->id;
        $bookings = Booking::where('producer_id', $producer_id)
            ->whereNotIn('status', ['reject', 'rejected', 'draft'])
            ->selectRaw("
                    COUNT(*) AS totalRow,
                    SUM(CASE WHEN status = 'on process' THEN 1 ELSE 0 END) AS pendingRow,
                    SUM(CASE WHEN status IN ('approved', 'success') THEN 1 ELSE 0 END) AS approveRow
                ")
            ->first();
        $films = Film::where('producer_id', $producer_id)
            ->where('category', 'film')
            ->whereNotIn('status', ['reject', 'rejected', 'draft'])
            ->selectRaw("
                    COUNT(*) AS totalRow,
                    SUM(CASE WHEN status = 'on process' THEN 1 ELSE 0 END) AS pendingRow,
                    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approveRow
                ")
            ->first();
        $dramas = DramaApplication::where('producer_id', $producer_id)
            ->where('category', 'drama')
            ->whereNotIn('status', ['reject', 'rejected', 'draft'])
            ->selectRaw("
                    COUNT(*) AS totalRow,
                    SUM(CASE WHEN status = 'on process' THEN 1 ELSE 0 END) AS pendingRow,
                    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approveRow
                ")
            ->first();
        $docufilms = DocufilmApplication::where('producer_id', $producer_id)
            ->where('category', 'docufilm')
            ->whereNotIn('status', ['reject', 'rejected', 'draft'])
            ->selectRaw("
                    COUNT(*) AS totalRow,
                    SUM(CASE WHEN status = 'on process' THEN 1 ELSE 0 END) AS pendingRow,
                    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approveRow
                ")
            ->first();
        $reality = RealityApplication::where('producer_id', $producer_id)
            ->where('category', 'reality')
            ->whereNotIn('status', ['reject', 'rejected', 'draft'])
            ->selectRaw("
                    COUNT(*) AS totalRow,
                    SUM(CASE WHEN status = 'on process' THEN 1 ELSE 0 END) AS pendingRow,
                    SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) AS approveRow
                ")
            ->first();

        return view('producers.mainView.dashboard', compact('bookings', 'films', 'dramas', 'docufilms', 'reality'));
    }

    // Producer Booking
    public function booking()
    {
        if (!Auth::guard('producer')->check()) {
            $booking_requests = Booking::join('producers', 'producers.id', '=', 'bookings.producer_id')
                ->join('filmapplications', 'filmapplications.id', '=', 'bookings.film_id', 'left')
                ->select('bookings.*', 'producers.organization_name as producer_name', 'filmapplications.film_title')
                ->where('bookings.status', 'on process')
                ->orderByDesc('bookings.id')
                ->get();
            return view('producers.mainView.booking', compact('booking_requests'));
        } else {
            $booking_requests = Booking::join('producers', 'producers.id', '=', 'bookings.producer_id', 'left')
                ->join('filmapplications', 'filmapplications.id', '=', 'bookings.film_id', 'left')
                ->where('bookings.producer_id', Auth::guard('producer')->user()->id)
                ->whereIn('bookings.status', ['draft', 'on process'])
                ->select('bookings.*', 'producers.organization_name as producer_name', 'filmapplications.film_title')
                ->orderByDesc('bookings.id')
                ->get();
            return view('producers.mainView.prod_booking', compact('booking_requests'));
        }
        return route('dashboard');
    }

    public function approved()
    {
        if (!Auth::guard('producer')->check()) {
            $booking_requests = Booking::join('producers', 'producers.id', '=', 'bookings.producer_id')
                ->join('filmapplications', 'filmapplications.id', '=', 'bookings.film_id', 'left')
                ->select('bookings.*', 'producers.organization_name as producer_name', 'filmapplications.film_title')
                ->where('bookings.status', 'approved')->whereIn('bookings.pay_status', ['pending', 'canceled'])
                ->orderByDesc('bookings.id')
                ->get();
        } else {
            $booking_requests = Booking::join('producers', 'producers.id', '=', 'bookings.producer_id', 'left')
                ->join('filmapplications', 'filmapplications.id', '=', 'bookings.film_id', 'left')
                ->where('bookings.producer_id', Auth::guard('producer')->user()->id)
                ->where('bookings.status', 'approved')->whereIn('bookings.pay_status', ['pending', 'canceled'])
                ->select('bookings.*', 'producers.organization_name as producer_name', 'filmapplications.film_title')
                ->orderByDesc('bookings.id')
                ->get();
        }

        return view('producers.mainView.booking', compact('booking_requests'));
    }

    public function paid()
    {
        if (!Auth::guard('producer')->check()) {
            $booking_requests = Booking::join('producers', 'producers.id', '=', 'bookings.producer_id')
                ->join('filmapplications', 'filmapplications.id', '=', 'bookings.film_id', 'left')
                ->select('bookings.*', 'producers.organization_name as producer_name', 'filmapplications.film_title')
                ->whereIn('bookings.pay_status', ['paid', 'refound'])
                ->orderByDesc('bookings.id')
                ->get();
        } else {
            $booking_requests = Booking::join('producers', 'producers.id', '=', 'bookings.producer_id', 'left')
                ->join('filmapplications', 'filmapplications.id', '=', 'bookings.film_id', 'left')
                ->where('bookings.producer_id', Auth::guard('producer')->user()->id)
                ->whereIn('bookings.pay_status', ['paid', 'refound'])
                ->select('bookings.*', 'producers.organization_name as producer_name', 'filmapplications.film_title')
                ->orderByDesc('bookings.id')
                ->get();
        }

        return view('producers.mainView.booking', compact('booking_requests'));
    }

    public function rejected()
    {
        if (!Auth::guard('producer')->check()) {
            $booking_requests = Booking::join('producers', 'producers.id', '=', 'bookings.producer_id')
                ->join('filmapplications', 'filmapplications.id', '=', 'bookings.film_id', 'left')
                ->select('bookings.*', 'producers.organization_name as producer_name', 'filmapplications.film_title')
                ->where('bookings.status', 'reject')
                ->orderByDesc('bookings.id')
                ->get();
        } else {
            $booking_requests = Booking::join('producers', 'producers.id', '=', 'bookings.producer_id', 'left')
                ->join('filmapplications', 'filmapplications.id', '=', 'bookings.film_id', 'left')
                ->where('bookings.producer_id', Auth::guard('producer')->user()->id)
                ->where('bookings.status', 'reject')
                ->select('bookings.*', 'producers.organization_name as producer_name', 'filmapplications.film_title')
                ->orderByDesc('bookings.id')
                ->get();
        }

        return view('producers.mainView.booking', compact('booking_requests'));
    }


    // Producer Create Booking Page
    public function create_page()
    {
        if (!Auth::guard('producer')->check()) {
            Flash::error('First Login');
            return redirect(url('/login'));
        }
        return view('producers.mainView.create_page');
    }
    // Producer Get Application List by Film Type
    public function get_application(Request $request)
    {
        $user = Auth::guard('producer')->user();
        // if ($request->filmType == 'drama') {
        //     $items = DramaApplication::where('producer_id', $user->id)->where('status', 'approved')->get();
        // } elseif ($request->filmType == 'realityshow') {
        //     $items = RealityApplication::where('producer_id', $user->id)->where('status', 'approved')->get();
        // } elseif ($request->filmType == 'docufilm') {
        //     $items = DocufilmApplication::where('producer_id', $user->id)->where('status', 'approved')->get();
        // } else {
        //     $items = Film::where('producer_id', $user->id)->where('status', 'approved')->get();
        // }

        $items = Film::where('producer_id', $user->id)->where('status', 'approved')->where('category', $request->filmType)->get();

        return response()->json($items);
    }
    // Producer Get Applicant Balance
    public function get_applicant_balance(Request $request)
    {

        $user_id = Auth::guard('producer')->user()->id;
        $items = ProducerBalance::where('producer_id', $user_id)->first();
        $balance = !empty($items->current_balance) ? $items->current_balance : 0;
        return response()->json($balance);
    }
    // Producer Get Items by Category
    public function get_items_by_category(Request $request)
    {
        $cat_id = $request->category_id;
        $service_type = $request->service_type;
        $items = Item::where('cat_id', $cat_id)->where('service_type', $service_type)->get();
        return response()->json($items);
    }
    // Producer Get Shift
    public function get_shift_by_item(Request $request)
    {

        $item_id = $request->item_id;
        $Shift = Shift::where('item_id', $item_id)->get();
        return response()->json($Shift);
    }
    // Producer Get Booking Date by Item and Service Type
    public function get_booking_date(Request $request)
    {
        $item_id = $request->item_id;
        $service_type = $request->service_type;

        if ($service_type == 'day') {
            $bookedDetails = BookingDetail::where('item_id', $item_id)
                ->whereHas('booking', function ($q) {
                    $q->whereIn('status', ['approved', 'on process', 'draft', 'reject']);
                })
                ->with('booking:id,status')
                ->select('start_date', 'end_date', 'booking_id')
                ->get();

            $approved_dates = [];
            $pending_dates = []; // 'on process'
            $draft_dates = [];
            $rejected_dates = [];

            foreach ($bookedDetails as $detail) {
                $range = ['from' => $detail->start_date, 'to' => $detail->end_date];
                if ($detail->booking->status == 'approved') {
                    $approved_dates[] = $range;
                } elseif ($detail->booking->status == 'on process') {
                    $pending_dates[] = $range;
                } elseif ($detail->booking->status == 'draft') {
                    $draft_dates[] = $range;
                } elseif ($detail->booking->status == 'reject') {
                    $rejected_dates[] = $range;
                }
            }

            return response()->json([
                'service_type' => 'day',
                'approved_dates' => $approved_dates,
                'pending_dates' => $pending_dates,
                'draft_dates' => $draft_dates,
                'rejected_dates' => $rejected_dates,
            ]);

        } else if ($service_type == 'shift') {

            $bookedDetails = BookingDetail::where('item_id', $item_id)
                ->whereHas('booking', function ($q) {
                    $q->whereIn('status', ['approved', 'on process']);
                })
                ->with('booking:id,status')
                ->select('start_date', 'end_date', 'shift_id', 'booking_id')
                ->get();

            $approved_shifts = [];
            $pending_shifts = [];

            foreach ($bookedDetails as $detail) {
                $current = new \DateTime($detail->start_date);
                $end = new \DateTime($detail->end_date);

                while ($current <= $end) {
                    $shift_booking = [
                        'date' => $current->format('Y-m-d'),
                        'shift_id' => $detail->shift_id,
                    ];

                    if ($detail->booking->status == 'approved') {
                        $approved_shifts[] = $shift_booking;
                    } else {
                        $pending_shifts[] = $shift_booking;
                    }
                    $current->modify('+1 day');
                }
            }

            $item_shifts = Shift::where('item_id', $item_id)->get();

            return response()->json([
                'service_type' => 'shift',
                'item_shifts' => $item_shifts,
                'approved_shifts' => $approved_shifts,
                'pending_shifts' => $pending_shifts,
            ]);
        }

        return response()->json(['error' => 'Invalid service type'], 400);
    }
    // Producer Add to Cart
    public function add_to_cart(Request $request)
    {
        $item_id = $request->item_id;
        $shift_id = $request->shift_id;
        $category_id = $request->category_id;
        $booking_start_date = $request->booking_start_date;
        $booking_end_date = $request->booking_end_date;
        $start_date = new DateTime($booking_start_date);
        $end_date = new DateTime($booking_end_date);
        $interval = $start_date->diff($end_date);
        $total_day = $interval->days + 1;
        $item = Item::join('itemunits', 'items.unit_id', '=', 'itemunits.id')
            ->where('items.id', $item_id)
            ->select('items.*', 'itemunits.name_bn as unit_name_bn')
            ->first();
        $item_category = ItemCategory::where('id', $category_id)->first();

        $data = [
            'item_id' => $item->id,
            'item_name' => $item->name_bn,
            'item_unit' => $item->unit_name_bn,
            'item_price' => $item->amount,
            'category_id' => $item_category->id,
            'item_category_name' => $item_category->name_bn,
            'booking_start_date' => $booking_start_date,
            'booking_end_date' => $booking_end_date,
            'total_day' => $total_day,
            'total_price' => $item->amount * $total_day,
            'shift_id' => null,
            'shift_name' => null
        ];

        if ($shift_id) {
            $shift = Shift::where('id', $shift_id)->first();
            if ($shift) {
                $data['shift_id'] = $shift->id;
                $data['shift_name'] = $shift->name;
            }
        }
        return response()->json($data);
    }
    
    private function generateBookId()
    {
        $todayPrefix = 'BOOK-' . date('ymd') . '-';
        $latest = Booking::where('book_id', 'like', $todayPrefix . '%')->orderByDesc('id')->first();

        if ($latest) {
            $parts = explode('-', $latest->book_id);
            $lastNum = (int) end($parts);
            $nextNum = $lastNum + 1;
        } else {
            $nextNum = 1;
        }

        $bookId = $todayPrefix . str_pad($nextNum, 4, '0', STR_PAD_LEFT);

        // Auto increment and check existence to guarantee uniqueness
        while (Booking::where('book_id', $bookId)->exists()) {
            $nextNum++;
            $bookId = $todayPrefix . str_pad($nextNum, 4, '0', STR_PAD_LEFT);
        }

        return $bookId;
    }

    // Booking item insert by producer
    public function booking_draft(Request $request)
    {
        // dd($request->all());
        $producer = Auth::guard('producer')->user();
        $role_id = $producer->group_id;
        $flow = ApprovalFlowMaster::where('name', 'like', '%Booking Flow%')->first();
        $step = ApprovalFlowSteps::where('from_role_id', $role_id)->where('flow_id', $flow->id)->first();
        $next = ApprovalFlowSteps::where('from_role_id', $step->to_role_id)->where('flow_id', $flow->id)->first();

        $request->validate([
            'total_price_input_total' => 'required|numeric|gt:0',
        ], [
            'total_price_input_total.required' => 'সর্বমোট মূল্য অবশ্যই প্রদান করতে হবে।',
            'total_price_input_total.numeric' => 'সর্বমোট মূল্য অবশ্যই একটি সংখ্যা হতে হবে।',
            'total_price_input_total.gt' => 'সর্বমোট মূল্য অবশ্যই ০ এর বেশি হতে হবে।',
        ]);

        DB::beginTransaction();
        try {
            // 1. Create Booking
            // Check if booking exists (edit mode)
            $booking_id = $request->input('booking_id'); // edit page থেকে hidden input
            if ($booking_id) {
                // Update existing booking
                $booking = Booking::findOrFail($booking_id);
                $booking->update([
                    'film_id' => $request->input('film_id'),
                    'film_type' => $request->input('film_type'),
                    'total_price' => $request->input('total_price_input_total'),
                    'remarks' => $request->input('remarks'),
                    'status' => 'draft', // বা form থেকে নেওয়া status
                ]);
                // Delete old details
                BookingDetail::where('booking_id', $booking->id)->delete();
            } else {
                // New booking insert
                $booking = Booking::create([
                    'book_id' => $this->generateBookId(),
                    'status' => 'draft',
                    'desk_id' => $step->to_role_id,
                    'film_id' => $request->input('film_id'),
                    'film_type' => $request->input('film_type'),
                    'producer_id' => $producer->id, // or pass producer_id from $request
                    'total_price' => $request->input('total_price_input_total'),
                    'remarks' => $request->input('remarks'),
                ]);

                // 3. Create approval request
                $data = array(
                    'flow_id' => $flow->id,
                    'request_type' => $flow->name,
                    'application_id' => $booking->id,
                    'prev_role_id' => $role_id,
                    'current_role_id' => $step->to_role_id,
                    'next_role_id' => $next->to_role_id ?? $step->to_role_id,
                    'status' => 'on process',
                    'created_by' => $producer->id,
                    'updated_by' => $producer->id,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                );
                $insert = ApprovalRequests::create($data);

                $data1 = array(
                    'master_id' => $booking->id,
                    'request_id' => $insert->id,
                    'request_type' => $flow->name,
                    'flow_id' => $flow->id,
                    'action_by' => $producer->id,
                    'action_role_id' => $role_id,
                    'next_role_id' => $step->to_role_id,
                    'status' => 'forward',
                    'remarks' => 'New Booking Created',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                );
                $insert1 = ApprovalLogs::create($data1);
            }

            // Insert Booking Details
            // 2. Loop through booking details
            $item_ids = $request->input('item_id');
            $shift_ids = $request->input('shift_id');
            $category_ids = $request->input('category_id');
            $start_dates = $request->input('booking_start_date');
            $end_dates = $request->input('booking_end_date');
            $item_price = $request->input('item_price');
            $total_prices = $request->input('total_price');

            // Check if item_ids is not empty before looping to avoid errors when no items are added
            if (!empty($item_ids)) {
                foreach ($item_ids as $i => $item_id) {
                    $start = \Carbon\Carbon::parse($start_dates[$i]);
                    $end = \Carbon\Carbon::parse($end_dates[$i]);
                    $total_day = $start->diffInDays($end) + 1;
                    BookingDetail::create([
                        'booking_id' => $booking->id,
                        'catagori' => $category_ids[$i],
                        'item_id' => $item_id,
                        'shift_id' => !empty($shift_ids[$i]) ? $shift_ids[$i] : null,
                        'amount' => $item_price[$i], // Assuming amount is the quantity of items booked, adjust as necessary
                        'start_date' => $start_dates[$i],
                        'end_date' => $end_dates[$i],
                        'total_day' => $total_day,
                        'total_amount' => $total_prices[$i],
                    ]);
                }
            }

            DB::commit();
            Flash::success('Booking draft created successfully!');
            return redirect(route('producer.booking'));
        } catch (\Exception $e) {
            DB::rollBack();
            Flash::error('Failed to create booking draft: ' . $e->getMessage());
            return back()->with('error', 'Failed to create booking draft: ' . $e->getMessage());
        }
    }
    // Edit Booking status from draft to on process
    function edit_draft($encryptedId)
    {
        try {
            $id = Crypt::decrypt($encryptedId); // decrypt the ID
            $film = Booking::findOrFail($id);
            $details = BookingDetail::with('item')->where('booking_id', $id)->get();

            return view('producers.mainView.edit_draft', [
                'film' => $film,
                'details' => $details
            ]);
        } catch (\Exception $e) {
            abort(404);
        }
    }
    // Booking item insert by producer
    public function producer_booking_request(Request $request)
    {
        // dd($request->all());
        $producer = Auth::guard('producer')->user();
        $role_id = $producer->group_id;
        $flow = ApprovalFlowMaster::where('name', 'like', '%Booking Flow%')->first();
        $step = ApprovalFlowSteps::where('from_role_id', $role_id)->where('flow_id', $flow->id)->first();
        $next = ApprovalFlowSteps::where('from_role_id', $step->to_role_id)->where('flow_id', $flow->id)->first();

        DB::beginTransaction();
        try {
            // Check if environment is development or local
            $isDev = app()->environment('local', 'dev', 'development')
                || str_contains($request->getHost(), 'dev.fdcmis.com')
                || config('app.env') === 'local';

            $defaultStatus = $isDev ? 'approved' : 'on process';
            $defaultPayStatus = $isDev ? 'pending' : null;
            $defaultExpiredAt = $isDev ? \Carbon\Carbon::now()->addDays(30)->format('Y-m-d H:i:s') : null;

            // 1. Create Booking
            // Check if booking exists (edit mode)
            $booking_id = $request->input('booking_id'); // edit page থেকে hidden input
            if ($booking_id) {
                // Update existing booking
                $booking = Booking::findOrFail($booking_id);
                $booking->update([
                    'film_id' => $request->input('film_id'),
                    'film_type' => $request->input('film_type'),
                    'total_price' => $request->input('total_price_input_total'),
                    'remarks' => $request->input('remarks'),
                    'status' => $defaultStatus,
                    'pay_status' => $defaultPayStatus,
                    'exprired_at' => $defaultExpiredAt,
                ]);
                // Delete old details
                BookingDetail::where('booking_id', $booking_id)->delete();
            } else {
                // New booking insert
                $booking = Booking::create([
                    'book_id' => $this->generateBookId(),
                    'status' => $defaultStatus,
                    'pay_status' => $defaultPayStatus,
                    'exprired_at' => $defaultExpiredAt,
                    'desk_id' => $step->to_role_id,
                    'film_id' => $request->input('film_id'),
                    'film_type' => $request->input('film_type'),
                    'producer_id' => $producer->id, // or pass producer_id from $request
                    'total_price' => $request->input('total_price_input_total'),
                    'remarks' => $request->input('remarks'),
                ]);

                // 3. Create approval request
                $data = array(
                    'flow_id' => $flow->id,
                    'request_type' => $flow->name,
                    'application_id' => $booking->id,
                    'prev_role_id' => $role_id,
                    'current_role_id' => $step->to_role_id,
                    'next_role_id' => $next->to_role_id ?? $step->to_role_id,
                    'status' => $defaultStatus,
                    'created_by' => $producer->id,
                    'updated_by' => $producer->id,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                );
                $insert = ApprovalRequests::create($data);

                $data1 = array(
                    'master_id' => $booking->id,
                    'request_id' => $insert->id,
                    'request_type' => $flow->name,
                    'flow_id' => $flow->id,
                    'action_by' => $producer->id,
                    'action_role_id' => $role_id,
                    'next_role_id' => $step->to_role_id,
                    'status' => $isDev ? 'approved' : 'forward',
                    'remarks' => $isDev ? 'Auto-approved on Dev Server' : 'New Booking Created',
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                );
                $insert1 = ApprovalLogs::create($data1);
            }

            // 2. Loop through booking details
            $item_ids = $request->input('item_id');
            $shift_ids = $request->input('shift_id');
            $category_ids = $request->input('category_id');
            $start_dates = $request->input('booking_start_date');
            $end_dates = $request->input('booking_end_date');
            $item_price = $request->input('item_price');
            $total_prices = $request->input('total_price');

            foreach ($item_ids as $i => $item_id) {
                $start = \Carbon\Carbon::parse($start_dates[$i]);
                $end = \Carbon\Carbon::parse($end_dates[$i]);
                $total_day = $start->diffInDays($end) + 1;
                BookingDetail::create([
                    'booking_id' => $booking->id,
                    'catagori' => $category_ids[$i],
                    'item_id' => $item_id,
                    'shift_id' => !empty($shift_ids[$i]) ? $shift_ids[$i] : null,
                    'amount' => $item_price[$i],
                    'start_date' => $start_dates[$i],
                    'end_date' => $end_dates[$i],
                    'total_day' => $total_day,
                    'total_amount' => $total_prices[$i],
                ]);
            }

            DB::commit();
            if ($isDev) {
                Flash::success('Booking created and auto-approved for testing!');
                return redirect(route('producer.approved'));
            }
            Flash::success('Booking created successfully!');
            return redirect(route('producer.booking'));
        } catch (\Exception $e) {
            DB::rollBack();
            Flash::error('Failed to create booking: ' . $e->getMessage());
            return back()->with('error', 'Failed to create booking: ' . $e->getMessage());
        }
    }

    public function forward_table(Request $request)
    {
        $user = Auth::user()->user_role;
        $producers = Booking::latest()->where('bookings.status', 'on process');
        if ($user != 1) {
            $producers =  $producers->where('bookings.desk_id', $user);
        }
        $producers = $producers->join('producers', 'producers.id', '=', 'bookings.producer_id')
            ->select('bookings.*', 'producers.organization_name as producer_name')->get();
        return view('producers.mainView.booking')->with('booking_requests', $producers);
    }

    public function forward($booking, $desk)
    {
        $booking = Booking::join('producers', 'producers.id', '=', 'bookings.producer_id')
                ->join('filmapplications', 'filmapplications.id', '=', 'bookings.film_id', 'left')
                ->select('bookings.*', 'producers.organization_name as producer_name', 'filmapplications.film_title')
                ->where('bookings.id', $booking)
                ->orderByDesc('bookings.id')
                ->first();

        $app_id = $booking->id;
        $role_id = $booking->desk_id;
        $auth_user = ApprovalRequests::where('application_id', $app_id)->where('request_type', 'Booking Flow')->where('current_role_id', $role_id)->first();
        $logs = ApprovalLogs::where('request_id', $auth_user->id)->where('flow_id', $auth_user->flow_id)->get();
        $flow = ApprovalFlowSteps::where('from_role_id', $role_id)->where('flow_id', $auth_user->flow_id)->first();
        $last = ApprovalFlowSteps::where('flow_id', $auth_user->flow_id)->orderByDesc('step_order')->first();
        // dd($booking);
        return view('producers.mainView.forward', [
            'booking' => $booking,
            'auth_user' => $auth_user,
            'logs' => $logs,
            'flow' => $flow,
            'last' => $last,
            'current_role' => $role_id
        ]);
    }

    public function update_status(Request $request)
    {
        $booking = Booking::find($request->booking);
        $steps = ApprovalRequests::find($request->request_id);
        if ($request->status == 'backward') {
            $prev = ApprovalFlowSteps::where('to_role_id', $steps->prev_role_id)->where('flow_id', $steps->flow_id)->first();
            $prev_role_id = !empty($prev->from_role_id) ? $prev->from_role_id : $steps->current_role_id;
            $current_role_id = $steps->prev_role_id;
            $next_role_id = $steps->current_role_id;
            $fstatus = 'backward';
            $status = "on process";
        } else if ($request->status == 'forward') {
            $next = ApprovalFlowSteps::where('from_role_id', $steps->next_role_id)->where('flow_id', $steps->flow_id)->first();
            $prev_role_id = $steps->current_role_id;
            $current_role_id = $steps->next_role_id;
            $next_role_id = !empty($next->to_role_id) ? $next->to_role_id : $steps->current_role_id;
            $fstatus = 'forward';
            $status = "on process";
        } else {
            $prev_role_id = $steps->current_role_id;
            $current_role_id = $steps->current_role_id;
            $next_role_id = $steps->current_role_id;
            $fstatus = $request->status;
            $status = $request->status;
        }

        if (empty(Auth::user())) {
            $users = Auth::guard('producer')->user();
            $user_id = $users->id;
            $user_role = $users->group_id;
        } else {
            $users = Auth::user();
            $user_id = $users->id;
            $user_role = $users->user_role;
        }

        // filmapplications
        $data = array(
            'desk_id' => $current_role_id,
            'status' => $status,
            'exprired_at' => $status === 'approved' ? date('Y-m-d H:i:s') : null,
            'pay_status' => $status === 'approved' ? 'pending' : null,
            'updated_by' => $user_id,
            'updated_at' => date('Y-m-d H:i:s'),
        );

        // approval_requests
        $data1 = array(
            'prev_role_id' => $prev_role_id,
            'current_role_id' => $current_role_id,
            'next_role_id' => $next_role_id,
            'status' => $status,
            'updated_by' => $user_id,
            'updated_at' => date('Y-m-d H:i:s'),
        );
        // approval_logs
        $data2 = array(
            'master_id' => $request->booking,
            'request_id' => $request->request_id,
            'request_type' => $steps->request_type,
            'flow_id' => $steps->flow_id,
            'action_by' => $user_id,
            'action_role_id' => $user_role,
            'next_role_id' => $current_role_id,
            'status' => $fstatus,
            'remarks' => $request->log_remarks,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_by' => $user_id,
            'updated_at' => date('Y-m-d H:i:s'),
        );

        ## Get producer data
        $producer = Producer::findOrFail($booking->producer_id);

        try {
            \DB::beginTransaction();
            Booking::where('id', $request->booking)->update($data);
            ApprovalRequests::where('id', $request->request_id)->update($data1);
            ApprovalLogs::create($data2);
            \DB::commit();

            ## Send mail
            if ($request->status === 'approved' || $request->status === 'reject') {
                try {
                    Mail::to($producer->email)->queue(new NotificationMail([
                        'type' => 'service_acceptance',
                        'subject' => 'আপনার আবেদন গ্রহণ করা হয়েছে - ' . $steps->request_type,
                        'producer_name' => $producer->owners_name,
                        'status' => $request->status,
                        'service_name' => $steps->request_type,
                        'title' => $film->film_title
                    ]));
                } catch (\Throwable $e) {
                    \Log::error('Mail failed', ['error' => $e->getMessage()]);
                }
            }

            Flash::success('Booking updated successfully.');
        } catch (\Exception $e) {
            \DB::rollBack();
            Flash::error('Booking update failed. Please try again later.');
        }

        return redirect(route('producerBooking.forward.table'));
    }

    public function approve_booking($id)
    {

        $booking = Booking::find($id);

        if (empty($booking)) {
            Flash::error('Booking not found');
            return redirect(route('producer.booking'));
        }

        $booking->status = 'approved';
        $booking->save();

        Flash::success('Booking approved successfully!');
        return redirect(route('producer.booking_details', $id));
    }

    public function show_booking_details($id)
    {


        $booking = Booking::with(['details.item', 'details.shift', 'film', 'producer'])->find($id);

        if (empty($booking)) {
            Flash::error('Booking not found');
            return redirect(route('producer.booking'));
        }

        return view('producers.mainView.booking_details', compact('booking'));
    }
}

