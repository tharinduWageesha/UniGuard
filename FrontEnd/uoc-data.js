/**
 * University of Colombo (UOC), Sri Lanka — Official Institutional Master Data
 * Single source of truth for Faculties, Departments, Security Sectors, Campus Gates,
 * Venues, and Official Emergency Contacts across UniGuard portals.
 */
window.UOC_DATA = {
  university: {
    name: "University of Colombo",
    shortName: "UOC",
    address: "College House, 94 Cumaratunga Munidasa Mawatha, Colombo 03, Sri Lanka",
    reidAvenueAddress: "Reid Avenue (Philip Gunawardena Mawatha), Colombo 07, Sri Lanka",
    ucscAddress: "No. 35, Reid Avenue, Colombo 07, Sri Lanka",
    medicineAddress: "No. 25, Kynsey Road, Colombo 08, Sri Lanka",
    generalPhone: "+94 11 258 1835",
    altPhones: ["+94 11 258 4695", "+94 11 258 5509"],
    marshalOfficePhone: "+94 11 255 9906",
    collegeHouseGatePhone: "+94 11 364 0443",
    ucscPhone: "+94 11 258 1245",
    website: "https://cmb.ac.lk"
  },

  faculties: [
    {
      value: "UCSC",
      label: "UCSC (University of Colombo School of Computing)",
      departments: [
        "Department of Computation and Intelligent Systems (CIS)",
        "Department of Information Systems Engineering (ISE)",
        "Department of Communication and Media Technologies (CMT)"
      ],
      programmes: [
        "BSc in Computer Science",
        "BSc (Hons) in Computer Science",
        "BSc (Hons) in Software Engineering",
        "BSc in Information Systems",
        "BSc (Hons) in Information Systems",
        "BIT (External)",
        "MCS / MSc in Computer Science"
      ]
    },
    {
      value: "Faculty of Science",
      label: "Faculty of Science",
      departments: [
        "Department of Chemistry",
        "Department of Mathematics",
        "Department of Nuclear Science",
        "Department of Physics",
        "Department of Plant Sciences",
        "Department of Statistics",
        "Department of Zoology and Environment Sciences"
      ],
      programmes: [
        "BSc in Physical Science",
        "BSc in Biological Science",
        "BSc (Hons) in Chemistry",
        "BSc (Hons) in Mathematics",
        "BSc (Hons) in Physics",
        "BSc (Hons) in Statistics",
        "BSc (Hons) in Nuclear Medical Science",
        "BSc (Hons) in Biochemistry & Molecular Biology",
        "BSc (Hons) in Industrial Statistics & Mathematical Finance"
      ]
    },
    {
      value: "Faculty of Arts",
      label: "Faculty of Arts",
      departments: [
        "Department of Buddhist Studies",
        "Department of Communication and Creative Arts",
        "Department of Demography",
        "Department of Economics",
        "Department of English",
        "Department of English Language Teaching",
        "Department of Geography",
        "Department of History",
        "Department of Information Technology",
        "Department of International Relations",
        "Department of Political Science and Public Policy",
        "Department of Sinhala",
        "Department of Sociology"
      ],
      programmes: [
        "Bachelor of Arts (General)",
        "BA (Hons) in Economics",
        "BA (Hons) in International Relations",
        "BA (Hons) in Political Science",
        "BA (Hons) in Sociology",
        "BA (Hons) in English",
        "BA (Hons) in Geography",
        "BA (Hons) in Demography",
        "BA (Hons) in Sinhala"
      ]
    },
    {
      value: "Faculty of Management & Finance",
      label: "Faculty of Management & Finance",
      departments: [
        "Department of Accounting",
        "Department of Business Economics",
        "Department of Decision Sciences",
        "Department of Finance",
        "Department of Human Resources Management",
        "Department of Management and Organization Studies",
        "Department of Marketing"
      ],
      programmes: [
        "BBA (Hons) in Accounting",
        "BBA (Hons) in Finance",
        "BBA (Hons) in Business Economics",
        "BBA (Hons) in Human Resource Management",
        "BBA (Hons) in Marketing",
        "BBA (Hons) in Management and Organization Studies",
        "BBA (Hons) in International Business",
        "MBA"
      ]
    },
    {
      value: "Faculty of Law",
      label: "Faculty of Law",
      departments: [
        "Department of Commercial Law",
        "Department of Private and Comparative Law",
        "Department of Public and International Law"
      ],
      programmes: [
        "Bachelor of Laws (LLB Hons)",
        "Master of Laws (LLM)"
      ]
    },
    {
      value: "Faculty of Education",
      label: "Faculty of Education",
      departments: [
        "Department of Educational Psychology",
        "Department of Humanities Education",
        "Department of Science and Technology Education",
        "Department of Social Science Education"
      ],
      programmes: [
        "Bachelor of Education (BEd Hons)",
        "Postgraduate Diploma in Education (PGDE)",
        "Master of Education (MEd)"
      ]
    },
    {
      value: "Faculty of Medicine",
      label: "Faculty of Medicine (Kynsey Road)",
      departments: [
        "Department of Anaesthesiology and Critical Care",
        "Department of Anatomy, Genetics and Biomedical Informatics",
        "Department of Biochemistry and Molecular Biology",
        "Department of Clinical Medicine",
        "Department of Community Medicine",
        "Department of Family Medicine",
        "Department of Forensic Medicine and Toxicology",
        "Department of Medical Education",
        "Department of Medical Humanities",
        "Department of Medical Microbiology and Immunology",
        "Department of Medical Technology",
        "Department of Obstetrics and Gynaecology",
        "Department of Paediatrics",
        "Department of Parasitology",
        "Department of Pathology",
        "Department of Pharmacology",
        "Department of Physiology",
        "Department of Psychiatry",
        "Department of Surgery",
        "Allied Health Sciences Unit"
      ],
      programmes: [
        "MBBS (Bachelor of Medicine, Bachelor of Surgery)",
        "BSc (Hons) in Physiotherapy"
      ]
    },
    {
      value: "Faculty of Technology",
      label: "Faculty of Technology (Pitipana, Homagama)",
      departments: [
        "Department of Agricultural Technology",
        "Department of Environmental Technology",
        "Department of Information and Communication Technology",
        "Department of Instrumentation and Automation Technology"
      ],
      programmes: [
        "BET (Hons) in Agricultural Technology",
        "BET (Hons) in Environmental Technology",
        "BET (Hons) in Instrumentation and Automation",
        "BICT (Hons) in Information and Communication Technology"
      ]
    },
    {
      value: "Faculty of Nursing",
      label: "Faculty of Nursing (Pitipana, Homagama)",
      departments: [
        "Department of Basic Science and Social Science",
        "Department of Clinical Nursing",
        "Department of Fundamental Nursing"
      ],
      programmes: [
        "BSc (Hons) in Nursing"
      ]
    },
    {
      value: "Faculty of Graduate Studies",
      label: "Faculty of Graduate Studies (FGS)",
      departments: [
        "Graduate Studies Academic Division"
      ],
      programmes: [
        "Postgraduate Diploma",
        "Master of Philosophy (MPhil)",
        "Doctor of Philosophy (PhD)"
      ]
    },
    {
      value: "Faculty of Indigenous Medicine",
      label: "Faculty of Indigenous Medicine (Rajagiriya)",
      departments: [
        "Department of Ayurveda",
        "Department of Unani"
      ],
      programmes: [
        "BAMS (Bachelor of Ayurveda Medicine and Surgery)",
        "BUMS (Bachelor of Unani Medicine and Surgery)"
      ]
    },
    {
      value: "Sri Palee Campus",
      label: "Sri Palee Campus (Horana)",
      departments: [
        "Department of Mass Media",
        "Department of Performing Arts"
      ],
      programmes: [
        "BA (Hons) in Mass Media",
        "BA (Hons) in Performing Arts"
      ]
    },
    {
      value: "Institutes & Central Administration",
      label: "University Institutes & College House Administration",
      departments: [
        "College House — Office of the Vice-Chancellor",
        "College House — Registrar's Office & Academic Branch",
        "College House — Finance Branch",
        "Marshal Office & Campus Security Division",
        "University Main Library",
        "Student Welfare & Hostel Administration",
        "Institute of Biochemistry, Molecular Biology & Biotechnology (IBMBB)",
        "Postgraduate Institute of Medicine (PGIM)",
        "Institute of Human Resource Advancement (IHRA)",
        "National Institute of Library & Information Sciences (NILIS)",
        "Institute for Agro-Technology and Rural Sciences (IARS)"
      ],
      programmes: []
    }
  ],

  gates: [
    "Gate 01 - College House Main Gate (Thurstan Rd)",
    "Gate 02 - Reid Avenue Main Gate (Arts & Library)",
    "Gate 03 - UCSC Gate (35 Reid Avenue)",
    "Gate 04 - Science Faculty Gate (Thurstan Rd)",
    "Gate 05 - Management & Law Gate (Reid Ave)",
    "Gate 06 - New Arts Theatre (NAT) Gate",
    "Gate 07 - Medical Faculty Gate (Kynsey Rd)",
    "Gate 08 - University Grounds / Gymnasium Gate"
  ],

  sectors: [
    "Main Gate Complex",
    "UCSC Sector & Computer Labs",
    "Science Block & Laboratories",
    "Arts Faculty Complex",
    "Faculty of Management & Finance",
    "Faculty of Law & Education",
    "College House & Administration",
    "Main Library Complex",
    "Faculty of Medicine (Kynsey Rd)",
    "Faculty of Technology & Nursing (Homagama)",
    "University Grounds & King George Hall",
    "Hostel Area & Perimeter"
  ],

  venues: [
    "New Arts Theatre (NAT)",
    "King George Hall (KGH)",
    "UCSC Auditorium (W001)",
    "UCSC Mini Auditorium",
    "College House — Senate Hall",
    "Faculty of Science — Prof. P.P.G.L. Siriwardena Auditorium",
    "Faculty of Management & Finance Auditorium",
    "Faculty of Law Auditorium",
    "Faculty of Education Auditorium",
    "Faculty of Medicine — Main Auditorium (Kynsey Rd)",
    "University Main Library Auditorium",
    "University Grounds — Reid Avenue",
    "UOC Gymnasium & Sports Complex"
  ],

  bindFacultyDepartments(facultySelectId, deptInputId, programmeInputId) {
    const facSel = document.getElementById(facultySelectId);
    const deptInput = document.getElementById(deptInputId);
    const progInput = programmeInputId ? document.getElementById(programmeInputId) : null;
    if (!facSel || !deptInput) return;

    let deptList = document.getElementById("uoc-departments-datalist");
    if (!deptList) {
      deptList = document.createElement("datalist");
      deptList.id = "uoc-departments-datalist";
      document.body.appendChild(deptList);
    }
    deptInput.setAttribute("list", "uoc-departments-datalist");

    let progList = null;
    if (progInput) {
      progList = document.getElementById("uoc-programmes-datalist");
      if (!progList) {
        progList = document.createElement("datalist");
        progList.id = "uoc-programmes-datalist";
        document.body.appendChild(progList);
      }
      progInput.setAttribute("list", "uoc-programmes-datalist");
    }

    const refresh = () => {
      const val = (facSel.value || "").trim().toLowerCase();
      const match = this.faculties.find(
        (f) => f.value.toLowerCase() === val || f.label.toLowerCase() === val
      );
      const depts = match
        ? match.departments
        : this.faculties.flatMap((f) => f.departments);

      deptList.innerHTML = depts.map((d) => `<option value="${d.replace(/"/g, "&quot;")}"></option>`).join("");

      if (progList) {
        const progs = match
          ? match.programmes
          : this.faculties.flatMap((f) => f.programmes);
        progList.innerHTML = progs.map((p) => `<option value="${p.replace(/"/g, "&quot;")}"></option>`).join("");
      }
    };

    facSel.addEventListener("change", refresh);
    refresh();
  }
};
