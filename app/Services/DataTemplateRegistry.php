<?php

namespace App\Services;

/**
 * Versioned CSV & XLSX Import Template Registry (Checkpoint 5.2).
 * Uses strictly synthetic example data, preserves leading-zero identifiers, and provides ID/EN instructions.
 */
class DataTemplateRegistry
{
    public const VERSION = 'v1.0';

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            'employees' => [
                'version' => self::VERSION,
                'label_id' => 'Data Karyawan (Bulk Employee)',
                'label_en' => 'Bulk Employee Data',
                'required_permissions' => ['employees.create_edit', 'employees.manage'],
                'required_module' => 'employees',
                'default_execution_mode' => 'partial',
                'headers' => ['employee_code', 'name', 'email', 'phone', 'department_name', 'position_title', 'contract_type', 'join_date', 'manager_code', 'work_shift_name', 'status'],
                'required' => ['employee_code', 'name', 'email', 'department_name'],
                'example_rows' => [
                    ['000101', 'Budi Santoso (Contoh)', 'budi.contoh@example.test', '081200001111', 'Operasional Produksi', 'Staff Operasional', 'PKWTT', '2026-01-15', '', 'Shift Pagi', 'active'],
                ],
                'notes_id' => 'Gunakan format tanggal YYYY-MM-DD. Kode karyawan diawali nol (mis. 000101) disimpan sebagai teks. Role Superadmin tidak dapat diimpor melalui spreadsheet.',
                'notes_en' => 'Use YYYY-MM-DD dates. Leading-zero IDs (e.g. 000101) are preserved as text. Superadmin roles cannot be assigned via spreadsheet.',
            ],
            'departments' => [
                'version' => self::VERSION,
                'label_id' => 'Struktur Organisasi & Divisi',
                'label_en' => 'Organization & Departments',
                'required_permissions' => ['departments.manage', 'settings.manage'],
                'required_module' => 'employees',
                'default_execution_mode' => 'atomic',
                'headers' => ['name', 'code', 'workspace_mode', 'parent_department_name', 'manager_employee_code'],
                'required' => ['name'],
                'example_rows' => [
                    ['Quality Assurance (Contoh)', 'QA-01', 'office', '', ''],
                ],
                'notes_id' => 'workspace_mode: office, field, atau full. Impor tidak akan menghapus divisi existing yang tidak ada di file.',
                'notes_en' => 'workspace_mode: office, field, or full. Missing departments are never silently deleted.',
            ],
            'shifts' => [
                'version' => self::VERSION,
                'label_id' => 'Jadwal Kerja & Shift',
                'label_en' => 'Work Schedules & Shifts',
                'required_permissions' => ['attendance.manage', 'settings.manage'],
                'required_module' => 'attendance',
                'default_execution_mode' => 'atomic',
                'headers' => ['name', 'code', 'start_time', 'end_time', 'break_minutes', 'is_overnight', 'working_days'],
                'required' => ['name', 'start_time', 'end_time'],
                'example_rows' => [
                    ['Shift Malam Pabrik (Contoh)', 'SHF-03', '22:00', '06:00', '60', '1', 'Mon,Tue,Wed,Thu,Fri,Sat'],
                ],
                'notes_id' => 'Format jam HH:MM. is_overnight: 1 jika melewati tengah malam, 0 jika tidak. Tidak mengubah historis absensi/payroll.',
                'notes_en' => 'Time format HH:MM. is_overnight: 1 for overnight shifts, 0 otherwise. Never alters historical attendance/payroll.',
            ],
            'attendance' => [
                'version' => self::VERSION,
                'label_id' => 'Rekap Absensi Historis',
                'label_en' => 'Historical Attendance Records',
                'required_permissions' => ['attendance.manage', 'employees.manage'],
                'required_module' => 'attendance',
                'default_execution_mode' => 'partial',
                'headers' => ['employee_code', 'attendance_date', 'clock_in', 'clock_out', 'status', 'source_reference'],
                'required' => ['employee_code', 'attendance_date', 'clock_in'],
                'example_rows' => [
                    ['000101', '2026-11-10', '08:00', '17:00', 'Hadir', 'HIST-IMPORT-001'],
                ],
                'notes_id' => 'Status: Hadir, Terlambat, Izin, Sakit, Alpha. Tidak menimpa catatan absensi pada periode payroll yang sudah dikunci/final.',
                'notes_en' => 'Status: Hadir, Terlambat, Izin, Sakit, Alpha. Never overwrites attendance linked to finalized payroll periods.',
            ],
            'leave_balances' => [
                'version' => self::VERSION,
                'label_id' => 'Saldo Awal & Penyesuaian Cuti',
                'label_en' => 'Leave Opening Balances & Adjustments',
                'required_permissions' => ['leave.review_hr', 'employees.manage'],
                'required_module' => 'leave',
                'default_execution_mode' => 'atomic',
                'headers' => ['employee_code', 'mode', 'days', 'reason', 'external_reference'],
                'required' => ['employee_code', 'mode', 'days', 'reason'],
                'example_rows' => [
                    ['000101', 'opening_balance', '12', 'Migrasi saldo awal tahun 2026', 'LV-OPEN-2026-001'],
                ],
                'notes_id' => 'mode: opening_balance atau adjustment. Saldo negatif ditolak. Tidak mengaktifkan akrual/rollover otomatis.',
                'notes_en' => 'mode: opening_balance or adjustment. Negative balances are rejected. Does not activate automatic accrual/rollover.',
            ],
            'compensation' => [
                'version' => self::VERSION,
                'label_id' => 'Kompensasi Karyawan (Terbatas HR/Finance)',
                'label_en' => 'Employee Compensation (Restricted HR/Finance)',
                'required_permissions' => ['payroll.manage', 'employees.view_salary'],
                'required_module' => 'payroll',
                'default_execution_mode' => 'atomic',
                'headers' => ['employee_code', 'salary_basis', 'base_salary', 'payroll_group_code', 'effective_date'],
                'required' => ['employee_code', 'salary_basis', 'base_salary'],
                'example_rows' => [
                    ['000101', 'monthly', '6500000', 'DEFAULT-MONTHLY', '2026-12-01'],
                ],
                'notes_id' => 'salary_basis: monthly, daily, hourly. Tidak mengonversi gaji bulanan ke mingguan/2-mingguan secara diam-diam dan tidak mengubah payroll final.',
                'notes_en' => 'salary_basis: monthly, daily, hourly. Never silently converts monthly salary to weekly/biweekly or modifies finalized payroll.',
            ],
            'recruitment' => [
                'version' => self::VERSION,
                'label_id' => 'Data Kandidat Rekrutmen',
                'label_en' => 'Recruitment Candidates',
                'required_permissions' => ['recruitment.manage', 'recruitment.assist'],
                'required_module' => 'recruitment',
                'default_execution_mode' => 'partial',
                'headers' => ['vacancy_title', 'applicant_name', 'applicant_email', 'phone', 'stage'],
                'required' => ['vacancy_title', 'applicant_name', 'applicant_email'],
                'example_rows' => [
                    ['Staff HRIS (Contoh)', 'Siti Aminah (Contoh)', 'siti.contoh@example.test', '081300002222', 'applied'],
                ],
                'notes_id' => 'Impor kandidat tidak pernah otomatis mempekerjakan (hire) atau membuat akun karyawan.',
                'notes_en' => 'Candidate import never automatically hires applicants or provisions employee accounts.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(string $domain): ?array
    {
        return self::definitions()[$domain] ?? null;
    }

    public static function buildTemplateBinary(string $domain, string $format = 'xlsx', string $locale = 'id'): array
    {
        $def = self::get($domain);
        if (! $def) {
            throw new \InvalidArgumentException("Unknown template domain: {$domain}");
        }

        $fmt = strtolower($format) === 'csv' ? 'csv' : 'xlsx';
        $filename = "aerohr_template_{$domain}_{$def['version']}.{$fmt}";

        if ($fmt === 'csv') {
            $binary = SpreadsheetSecurityService::generateCsv($def['headers'], $def['example_rows']);

            return ['filename' => $filename, 'mime' => 'text/csv; charset=UTF-8', 'binary' => $binary];
        }

        $instrHeaders = $locale === 'en'
            ? ['Field', 'Required', 'Guidance']
            : ['Kolom', 'Wajib', 'Panduan'];
        $instrRows = [
            ['Template Version', 'Meta', $def['version']],
            ['Notes', 'Info', $locale === 'en' ? $def['notes_en'] : $def['notes_id']],
        ];
        foreach ($def['headers'] as $h) {
            $req = in_array($h, $def['required'], true) ? ($locale === 'en' ? 'YES' : 'YA') : ($locale === 'en' ? 'Optional' : 'Opsional');
            $instrRows[] = [$h, $req, $h === 'employee_code' ? 'Text (leading zeros preserved)' : 'Valid value'];
        }

        $binary = SpreadsheetSecurityService::generateXlsx([
            'Data' => ['headers' => $def['headers'], 'rows' => $def['example_rows']],
            'Instructions' => ['headers' => $instrHeaders, 'rows' => $instrRows],
        ]);

        return [
            'filename' => $filename,
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'binary' => $binary,
        ];
    }
}
