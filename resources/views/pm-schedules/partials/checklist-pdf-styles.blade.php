{{-- CSS for partials/checklist-pdf-table, included inside a <style> tag of a dompdf view. --}}
        .legend {
            margin-bottom: 6px;
            font-size: 8.5px;
            color: #64748b;
        }

        table.checklist {
            width: 100%;
            border-collapse: collapse;
            font-size: 10px;
        }

        table.checklist thead { display: table-header-group; }

        table.checklist tr { page-break-inside: avoid; }

        table.checklist th,
        table.checklist td {
            border: 1px solid #cbd5e1;
            padding: 4px 6px;
        }

        table.checklist thead th {
            background: #e2e8f0;
            font-size: 8.5px;
            text-transform: uppercase;
            text-align: center;
        }

        table.checklist thead th.item { text-align: left; }

        table.checklist .action { width: 52px; text-align: center; }

        table.checklist .remarks { width: 150px; }

        table.checklist .section td {
            background: #f1f5f9;
            font-weight: bold;
        }

        table.checklist td.na { background: #e2e8f0; }

        .box {
            display: inline-block;
            width: 12px;
            height: 12px;
            border: 1px solid #475569;
            line-height: 9px;
            font-size: 10px;
            font-weight: bold;
            text-align: center;
            color: #15803d;
        }

        .box.required { border: 2px solid #b91c1c; }

        .rep {
            display: inline-block;
            margin-left: 4px;
            padding: 0 3px;
            border: 1px solid #b91c1c;
            color: #b91c1c;
            font-size: 7.5px;
            font-weight: bold;
        }

        .empty {
            padding: 16px;
            text-align: center;
            color: #94a3b8;
        }
