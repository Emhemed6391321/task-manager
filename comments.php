<?php
require_once 'bootstrap.php';

// لا يمكن الوصول لهذه الصفحة إلا للمستخدمين المسجلين
if (!isset($_SESSION['employee_id'])) {
    header('Location: login.php');
    exit;
}

// عند تحميل الصفحة، قم بتحديث كل التعليقات غير المقروءة إلى "مقروءة"
// هذا يتم عبر استدعاء API مخصص
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <?php include_once 'templates/head.php'; ?>
    <title>صندوق وارد التعليقات</title>
    <style>
        .comment-item {
            border-right: 4px solid transparent;
            transition: background-color 0.3s ease;
        }
        .comment-item.unread {
            background-color: #f8f9fa;
            border-right-color: var(--bs-primary);
        }
        .comment-item:hover {
            background-color: #f1f3f5;
        }
        .comment-content {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;  
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .avatar { width: 45px; height: 45px; border-radius: 50%; object-fit: cover; }
        .avatar-initials { width: 45px; height: 45px; border-radius: 50%; background-color: #6c757d; color: white; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 1.2rem; }
    </style>
</head>
<body>
    <?php include_once 'templates/header.php'; ?>

    <main class="container my-5">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="mb-0"><i class="fas fa-inbox text-primary me-2"></i> صندوق وارد التعليقات</h2>
                <p class="text-muted">أحدث المناقشات والردود على المهام التي تتابعها.</p>
            </div>
            <div class="btn-group" role="group" id="filter-buttons">
                <button type="button" class="btn btn-outline-secondary active" data-filter="all">الكل</button>
                <button type="button" class="btn btn-outline-secondary" data-filter="unread">الجديدة فقط</button>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-body p-0">
                <div id="comments-container" class="list-group list-group-flush">
                    <!-- Loading Spinner -->
                    <div class="text-center p-5">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">جارِ التحميل...</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <?php
    // دالة مساعدة لإنشاء الصور الرمزية
    function generate_avatar_comments($path, $name) {
        if ($path && file_exists($path)) {
            return '<img src="' . htmlspecialchars($path) . '" alt="' . htmlspecialchars($name) . '" class="avatar">';
        } else {
            $initial = mb_substr($name, 0, 1);
            return '<div class="avatar-initials">' . htmlspecialchars($initial) . '</div>';
        }
    }
    ?>

    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const commentsContainer = document.getElementById('comments-container');
        const filterButtons = document.getElementById('filter-buttons');
        let currentFilter = 'all';

        const fetchAndRenderComments = async (filter = 'all') => {
            commentsContainer.innerHTML = `<div class="text-center p-5"><div class="spinner-border text-primary" role="status"></div></div>`;
            
            try {
                // استدعاء API لجلب التعليقات وتحديث حالتها إلى "مقروءة"
                const response = await fetch(`api/comments_list.php?filter=${filter}&mark_as_read=true`);
                const result = await response.json();

                if (!result.success) {
                    throw new Error(result.message || 'فشل تحميل التعليقات.');
                }

                commentsContainer.innerHTML = '';
                if (result.data.length === 0) {
                    commentsContainer.innerHTML = `<div class="text-center p-5 text-muted">
                        <i class="fas fa-check-circle fa-3x mb-3"></i>
                        <p>لا توجد تعليقات لعرضها. أنت على اطلاع دائم!</p>
                    </div>`;
                    return;
                }

                result.data.forEach(comment => {
                    const unreadClass = comment.is_read == 0 ? 'unread' : '';
                    const commentElement = `
                        <a href="task_details.php?uid=${comment.task_uid}#comment-${comment.comment_id}" class="list-group-item list-group-item-action comment-item ${unreadClass}">
                            <div class="d-flex align-items-center">
                                <div class="me-3">
                                    ${generateAvatar(comment.avatar, comment.full_name)}
                                </div>
                                <div class="flex-grow-1">
                                    <div class="d-flex w-100 justify-content-between">
                                        <h6 class="mb-1">${comment.full_name} <small class="text-muted">علّق على:</small> ${comment.task_title}</h6>
                                        <small class="text-muted">${new Date(comment.created_at).toLocaleString('ar-EG')}</small>
                                    </div>
                                    <p class="mb-1 comment-content">${comment.content}</p>
                                </div>
                            </div>
                        </a>
                    `;
                    commentsContainer.insertAdjacentHTML('beforeend', commentElement);
                });
            } catch (error) {
                console.error('Error fetching comments:', error);
                commentsContainer.innerHTML = `<div class="alert alert-danger m-3">${error.message}</div>`;
            }
        };
        
        // دالة لإنشاء الصور الرمزية في JavaScript
        function generateAvatar(path, name) {
            // ملاحظة: لا يمكننا التحقق من وجود الملف عبر JS بسهولة، لذا سنعتمد على المسار
            if (path) {
                return `<img src="${path}" alt="${name}" class="avatar">`;
            } else {
                const initial = name.substring(0, 1).toUpperCase();
                return `<div class="avatar-initials">${initial}</div>`;
            }
        }

        filterButtons.addEventListener('click', (e) => {
            if (e.target.tagName === 'BUTTON') {
                filterButtons.querySelector('.active').classList.remove('active');
                e.target.classList.add('active');
                currentFilter = e.target.dataset.filter;
                fetchAndRenderComments(currentFilter);
            }
        });

        fetchAndRenderComments(currentFilter);
    });
    </script>
</body>
</html>