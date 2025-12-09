<?php
require_once 'bootstrap.php';
if (!isAdmin()) { die('ليس لديك صلاحية الوصول لهذه الصفحة.'); }
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <?php include_once 'templates/head.php'; ?>
    <title>إدارة المرفقات</title>
</head>
<body>
    <?php include_once 'templates/header.php'; ?>
    <main class="container mt-4 mb-5">
        <h3 class="mb-4"><i class="fas fa-paperclip"></i> إدارة مرفقات المهام</h3>
        
        <div class="card shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="fas fa-list-ul"></i> جميع المرفقات</span>
                <input type="text" id="searchInput" class="form-control form-control-sm w-25" placeholder="ابحث عن اسم ملف أو مهمة...">
            </div>
            <div class="card-body">
                <div id="attachments-table" class="table-responsive">
                    <p class="text-center text-muted" id="loading-message">جارِ تحميل المرفقات...</p>
                    <table class="table table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>معاينة</th>
                                <th>اسم الملف</th>
                                <th>المهمة المرتبطة</th>
                                <th>الموظف</th>
                                <th>تاريخ الرفع</th>
                                <th>إجراءات</th>
                            </tr>
                        </thead>
                        <tbody id="attachments-tbody">
                            <!-- سيتم ملء الصفوف هنا بواسطة JavaScript -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <script>
    document.addEventListener('DOMContentLoaded', async function() {
        const tableBody = document.getElementById('attachments-tbody');
        const loadingMessage = document.getElementById('loading-message');
        const searchInput = document.getElementById('searchInput');
        let allAttachments = [];

        async function fetchAttachments() {
            try {
                const response = await fetch('api/get_attachments.php');
                if (!response.ok) throw new Error('فشل تحميل المرفقات.');
                const result = await response.json();
                if (result.success) {
                    allAttachments = result.data;
                    renderTable(allAttachments);
                } else {
                    loadingMessage.textContent = result.message;
                    loadingMessage.classList.add('text-danger');
                }
            } catch (error) {
                loadingMessage.textContent = error.message;
                loadingMessage.classList.add('text-danger');
            }
        }
        
        function renderTable(data) {
            tableBody.innerHTML = '';
            if (data.length === 0) {
                loadingMessage.textContent = 'لا توجد مرفقات لعرضها.';
                loadingMessage.classList.remove('d-none');
            } else {
                loadingMessage.classList.add('d-none');
                data.forEach(item => {
                    const fileName = item.attachment_path.split('/').pop();
                    const fileExtension = fileName.split('.').pop().toLowerCase();
                    let preview = '';

                    if (['jpg', 'jpeg', 'png', 'gif'].includes(fileExtension)) {
                        preview = `<a href="${item.attachment_path}" target="_blank"><img src="${item.attachment_path}" alt="معاينة" width="50" height="50" style="object-fit: cover;"></a>`;
                    } else if (fileExtension === 'pdf') {
                        preview = '<i class="fas fa-file-pdf fa-2x text-danger"></i>';
                    } else {
                        preview = '<i class="fas fa-file fa-2x text-secondary"></i>';
                    }

                    const row = `
                        <tr>
                            <td>${preview}</td>
                            <td>${fileName}</td>
                            <td><a href="task_details.php?id=${item.task_id}">${item.task_uid} - ${item.task_title}</a></td>
                            <td>${item.uploader_name}</td>
                            <td>${new Date(item.created_at).toLocaleDateString('ar-EG')}</td>
                            <td>
                                <a href="${item.attachment_path}" class="btn btn-sm btn-outline-primary" download title="تنزيل"><i class="fas fa-download"></i></a>
                            </td>
                        </tr>
                    `;
                    tableBody.insertAdjacentHTML('beforeend', row);
                });
            }
        }
        
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const filteredData = allAttachments.filter(item => {
                const fileName = item.attachment_path.split('/').pop().toLowerCase();
                const taskTitle = item.task_title.toLowerCase();
                return fileName.includes(searchTerm) || taskTitle.includes(searchTerm);
            });
            renderTable(filteredData);
        });

        fetchAttachments();
    });
    </script>
</body>
</html>