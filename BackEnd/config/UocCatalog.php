<?php
/**
 * University of Colombo (UOC), Sri Lanka — Official Institutional Catalog
 * Shared reference data for faculties, departments, campus gates, security sectors,
 * venues, and official campus contacts.
 */
class UocCatalog
{
    public const UNIVERSITY_NAME = 'University of Colombo, Sri Lanka';
    public const ADDRESS = 'College House, 94 Cumaratunga Munidasa Mawatha, Colombo 03, Sri Lanka';
    public const GENERAL_PHONE = '+94 11 258 1835';
    public const MARSHAL_HOTLINE = '+94 11 255 9906';
    public const COLLEGE_HOUSE_GATE_PHONE = '+94 11 364 0443';

    public static function getGates(): array
    {
        return [
            'Gate 01 - College House Main Gate (Thurstan Rd)',
            'Gate 02 - Reid Avenue Main Gate (Arts & Library)',
            'Gate 03 - UCSC Gate (35 Reid Avenue)',
            'Gate 04 - Science Faculty Gate (Thurstan Rd)',
            'Gate 05 - Management & Law Gate (Reid Ave)',
            'Gate 06 - New Arts Theatre (NAT) Gate',
            'Gate 07 - Medical Faculty Gate (Kynsey Rd)',
            'Gate 08 - University Grounds / Gymnasium Gate',
        ];
    }

    public static function getSectors(): array
    {
        return [
            'Main Gate Complex',
            'UCSC Sector & Computer Labs',
            'Science Block & Laboratories',
            'Arts Faculty Complex',
            'Faculty of Management & Finance',
            'Faculty of Law & Education',
            'College House & Administration',
            'Main Library Complex',
            'Faculty of Medicine (Kynsey Rd)',
            'Faculty of Technology & Nursing (Homagama)',
            'University Grounds & King George Hall',
            'Hostel Area & Perimeter',
        ];
    }

    public static function getFaculties(): array
    {
        return [
            'UCSC' => [
                'Department of Computation and Intelligent Systems (CIS)',
                'Department of Information Systems Engineering (ISE)',
                'Department of Communication and Media Technologies (CMT)',
            ],
            'Faculty of Science' => [
                'Department of Chemistry',
                'Department of Mathematics',
                'Department of Nuclear Science',
                'Department of Physics',
                'Department of Plant Sciences',
                'Department of Statistics',
                'Department of Zoology and Environment Sciences',
            ],
            'Faculty of Arts' => [
                'Department of Buddhist Studies',
                'Department of Communication and Creative Arts',
                'Department of Demography',
                'Department of Economics',
                'Department of English',
                'Department of English Language Teaching',
                'Department of Geography',
                'Department of History',
                'Department of Information Technology',
                'Department of International Relations',
                'Department of Political Science and Public Policy',
                'Department of Sinhala',
                'Department of Sociology',
            ],
            'Faculty of Management & Finance' => [
                'Department of Accounting',
                'Department of Business Economics',
                'Department of Decision Sciences',
                'Department of Finance',
                'Department of Human Resources Management',
                'Department of Management and Organization Studies',
                'Department of Marketing',
            ],
            'Faculty of Law' => [
                'Department of Commercial Law',
                'Department of Private and Comparative Law',
                'Department of Public and International Law',
            ],
            'Faculty of Education' => [
                'Department of Educational Psychology',
                'Department of Humanities Education',
                'Department of Science and Technology Education',
                'Department of Social Science Education',
            ],
            'Faculty of Medicine' => [
                'Department of Anaesthesiology and Critical Care',
                'Department of Anatomy, Genetics and Biomedical Informatics',
                'Department of Biochemistry and Molecular Biology',
                'Department of Clinical Medicine',
                'Department of Community Medicine',
                'Department of Family Medicine',
                'Department of Forensic Medicine and Toxicology',
                'Department of Medical Education',
                'Department of Medical Humanities',
                'Department of Medical Microbiology and Immunology',
                'Department of Medical Technology',
                'Department of Obstetrics and Gynaecology',
                'Department of Paediatrics',
                'Department of Parasitology',
                'Department of Pathology',
                'Department of Pharmacology',
                'Department of Physiology',
                'Department of Psychiatry',
                'Department of Surgery',
                'Allied Health Sciences Unit',
            ],
            'Faculty of Technology' => [
                'Department of Agricultural Technology',
                'Department of Environmental Technology',
                'Department of Information and Communication Technology',
                'Department of Instrumentation and Automation Technology',
            ],
            'Faculty of Nursing' => [
                'Department of Basic Science and Social Science',
                'Department of Clinical Nursing',
                'Department of Fundamental Nursing',
            ],
            'Faculty of Graduate Studies' => [
                'Graduate Studies Academic Division',
            ],
            'Faculty of Indigenous Medicine' => [
                'Department of Ayurveda',
                'Department of Unani',
            ],
            'Sri Palee Campus' => [
                'Department of Mass Media',
                'Department of Performing Arts',
            ],
            'Institutes & Central Administration' => [
                'College House — Office of the Vice-Chancellor',
                'College House — Registrar\'s Office & Academic Branch',
                'College House — Finance Branch',
                'Marshal Office & Campus Security Division',
                'University Main Library',
                'Student Welfare & Hostel Administration',
                'Institute of Biochemistry, Molecular Biology & Biotechnology (IBMBB)',
                'Postgraduate Institute of Medicine (PGIM)',
                'Institute of Human Resource Advancement (IHRA)',
                'National Institute of Library & Information Sciences (NILIS)',
                'Institute for Agro-Technology and Rural Sciences (IARS)',
            ],
        ];
    }
}
