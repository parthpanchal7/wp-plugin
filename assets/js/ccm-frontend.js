document.addEventListener('DOMContentLoaded', function() {
 // --- Faculty Dashboard: Modern Tab Logic ---
    const tabButtons = document.querySelectorAll('.ccm-tab-btn');
    const displayPane = document.getElementById('ccm-dynamic-pane');
    
    if (tabButtons.length > 0 && displayPane) {
        tabButtons.forEach(button => {
            button.addEventListener('click', function(e) {
                e.preventDefault();
                
                // 1. Manage Active State (Close other tabs visually)
                document.querySelectorAll('.ccm-tab-btn').forEach(btn => btn.classList.remove('active'));
                this.classList.add('active');

                // 2. Gather Data
                const action = this.getAttribute('data-action');
                // const batchId = this.getAttribute('data-batch-id');
                const batchId = this.getAttribute('data-batch-id') || '';

                // 3. Show Loading State in the right pane
                displayPane.innerHTML = `
                    <div class="ccm-loading-state">
                        <div class="ccm-spinner"></div>
                        <p>Loading data...</p>
                    </div>`;

                // 4. Fetch Data
                const formData = new FormData();
                formData.append('action', action);
                formData.append('security', ccm_ajax.nonce);
                formData.append('batch_id', batchId);

                fetch(ccm_ajax.ajax_url, { method: 'POST', body: formData })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        displayPane.innerHTML = data.data.html;
                        
                        // Re-attach listeners based on what was loaded
                        if (action === 'ccm_get_batch_students') attachAttendanceSubmitListeners(batchId, displayPane);
                        if (action === 'ccm_get_batch_syllabus') attachSyllabusActionListeners(displayPane);
                        if (action === 'ccm_admin_manage_courses') attachAdminCourseListeners(displayPane);
                        if (action === 'ccm_admin_manage_batches') attachAdminBatchListeners(displayPane);
                        if (action === 'ccm_admin_manage_users') attachAdminUserListeners(displayPane);

                        // Hide "Close Report" button if it exists, since we use tabs now
                        const closeBtn = displayPane.querySelector('.ccm-close-report');
                        if(closeBtn) closeBtn.style.display = 'none';

                    } else {
                        displayPane.innerHTML = `<div class="ccm-alert ccm-alert-danger">${data.data || 'An error occurred.'}</div>`;
                    }
                })
                .catch(error => {
                    displayPane.innerHTML = '<div class="ccm-alert ccm-alert-danger">Connection error.</div>';
                });
            });
        });
    }

    // Function to handle the actual submission of attendance
    function attachAttendanceSubmitListeners(batchId, cardBody) {
        const form = cardBody.querySelector('.ccm-attendance-form');
        if (!form) return;

        form.addEventListener('submit', function(e) {
            e.preventDefault();
            const submitBtn = form.querySelector('button[type="submit"]');
            submitBtn.disabled = true;
            submitBtn.textContent = 'Saving...';

            const formData = new FormData(form);
            formData.append('action', 'ccm_submit_attendance');
            formData.append('security', ccm_ajax.nonce);
            formData.append('batch_id', batchId);
            
            // Get today's date in YYYY-MM-DD format
            const today = new Date().toISOString().split('T')[0];
            formData.append('date', today);

            fetch(ccm_ajax.ajax_url, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    form.innerHTML = '<div class="alert alert-success">Attendance saved successfully!</div>';
                    setTimeout(() => form.parentElement.remove(), 3000); // Auto-close after 3 seconds
                } else {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Save Attendance';
                    alert('Error saving attendance.');
                }
            });
        });
    }

    // --- Student Dashboard: Verify Topic Logic ---
    const verifyButtons = document.querySelectorAll('.ccm-verify-topic');
    
    verifyButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            
            const btn = this;
            const batchId = btn.getAttribute('data-batch');
            const topicId = btn.getAttribute('data-topic');
            
            // Disable button to prevent double-clicks
            btn.disabled = true;
            btn.textContent = 'Verifying...';

            const formData = new FormData();
            formData.append('action', 'ccm_student_verify_topic');
            formData.append('security', ccm_ajax.nonce);
            formData.append('batch_id', batchId);
            formData.append('topic_id', topicId);

            fetch(ccm_ajax.ajax_url, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Update the UI to show it was successful
                    const li = btn.closest('li');
                    btn.remove(); // Remove the button
                    
                    const badge = document.createElement('span');
                    badge.className = 'badge bg-info rounded-pill';
                    badge.textContent = 'Verified (Waiting on others)';
                    li.appendChild(badge);
                } else {
                    alert(data.data || 'An error occurred.');
                    btn.disabled = false;
                    btn.textContent = 'Confirm Completion';
                }
            })
            .catch(error => {
                alert('Connection error. Please try again.');
                btn.disabled = false;
                btn.textContent = 'Confirm Completion';
            });
        });
    });

    // --- Faculty Dashboard: Manage Syllabus Logic ---
    const actionButtons = document.querySelectorAll('button[data-batch-id]');
    
    actionButtons.forEach(button => {
        if (button.textContent.includes('Manage Syllabus')) {
            button.addEventListener('click', function(e) {
                e.preventDefault();
                const batchId = this.getAttribute('data-batch-id');
                const cardBody = this.closest('.card-body');
                
                let isAlreadyOpen = cardBody.querySelector('.ccm-syllabus-panel');
                closeAllPanels();
                if (isAlreadyOpen) return;

                const panelContainer = document.createElement('div');
                panelContainer.className = 'ccm-syllabus-panel mt-3 text-muted';
                panelContainer.innerHTML = '<em>Loading syllabus...</em>';
                cardBody.appendChild(panelContainer);

                // Fetch Syllabus HTML
                const formData = new FormData();
                formData.append('action', 'ccm_get_batch_syllabus');
                formData.append('security', ccm_ajax.nonce);
                formData.append('batch_id', batchId);

                fetch(ccm_ajax.ajax_url, { method: 'POST', body: formData })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        panelContainer.innerHTML = data.data.html;
                        attachSyllabusActionListeners(panelContainer);
                    } else {
                        panelContainer.innerHTML = '<div class="alert alert-danger">Error loading syllabus.</div>';
                    }
                });
            });
        }
    });

    // Handle clicks on the actual "Mark Done" buttons
    function attachSyllabusActionListeners(container) {
        const markButtons = container.querySelectorAll('.ccm-mark-topic-done');
        
        markButtons.forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                this.disabled = true;
                this.textContent = 'Saving...';

                const batchId = this.getAttribute('data-batch');
                const courseId = this.getAttribute('data-course');
                const topicId = this.getAttribute('data-topic');

                const formData = new FormData();
                formData.append('action', 'ccm_faculty_mark_topic');
                formData.append('security', ccm_ajax.nonce);
                formData.append('batch_id', batchId);
                formData.append('course_id', courseId);
                formData.append('topic_id', topicId);

                fetch(ccm_ajax.ajax_url, { method: 'POST', body: formData })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Swap the button for a success badge
                        const li = this.closest('li');
                        this.remove();
                        const badge = document.createElement('span');
                        badge.className = 'badge bg-info rounded-pill';
                        badge.textContent = 'Awaiting Student Verification';
                        li.appendChild(badge);
                    } else {
                        alert(data.data || 'Error saving topic.');
                        this.disabled = false;
                        this.textContent = 'Mark Done';
                    }
                });
            });
        });
    }

    // --- Faculty Dashboard: View Batch Report Logic ---
    const reportButtons = document.querySelectorAll('button[data-batch-id]');
    
    reportButtons.forEach(button => {
        if (button.textContent.includes('View Batch Report')) {
            button.addEventListener('click', function(e) {
                e.preventDefault();
                const batchId = this.getAttribute('data-batch-id');
                const cardBody = this.closest('.card-body');
                
                let isAlreadyOpen = cardBody.querySelector('.ccm-report-panel');
                closeAllPanels();
                if (isAlreadyOpen) return;

                const panelContainer = document.createElement('div');
                panelContainer.className = 'ccm-report-panel mt-3';
                panelContainer.innerHTML = '<em class="text-muted">Generating report...</em>';
                cardBody.appendChild(panelContainer);

                // Fetch Report HTML
                const formData = new FormData();
                formData.append('action', 'ccm_get_batch_report');
                formData.append('security', ccm_ajax.nonce);
                formData.append('batch_id', batchId);

                fetch(ccm_ajax.ajax_url, { method: 'POST', body: formData })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        panelContainer.innerHTML = data.data.html;
                        
                        // Attach close button listener
                        panelContainer.querySelector('.ccm-close-report').addEventListener('click', function() {
                            panelContainer.remove();
                        });
                    } else {
                        panelContainer.innerHTML = '<div class="alert alert-danger">Error generating report.</div>';
                    }
                })
                .catch(error => {
                    panelContainer.innerHTML = '<div class="alert alert-danger">Connection error.</div>';
                });
            });
        }
    });

    // Helper function to close any open panels across the dashboard
    function closeAllPanels() {
        document.querySelectorAll('.ccm-attendance-panel, .ccm-syllabus-panel, .ccm-report-panel').forEach(panel => {
            panel.remove();
        });
    }


    // --- Admin Dashboard: Form Submission & Toggle Handlers ---
    function attachAdminCourseListeners(container) {
        const form = container.querySelector('#ccm-admin-create-course-form');
        const toggleBtn = container.querySelector('#ccm-toggle-course-form');
        const cancelBtn = container.querySelector('#ccm-cancel-course-form');
        const formContainer = container.querySelector('#ccm-add-course-form-container');

        // 1. Handle Form Toggle UI
        if (toggleBtn && formContainer) {
            toggleBtn.addEventListener('click', function() {
                formContainer.style.display = 'block';
                this.style.display = 'none';
            });
        }
        if (cancelBtn && formContainer && toggleBtn) {
            cancelBtn.addEventListener('click', function() {
                formContainer.style.display = 'none';
                toggleBtn.style.display = 'block';
            });
        }

        // 2. Handle Form Submission
        if (!form) return;
        form.addEventListener('submit', function(e) {
            e.preventDefault(); 
            
            const submitBtn = form.querySelector('button[type="submit"]');
            const originalText = submitBtn.textContent;
            submitBtn.disabled = true;
            submitBtn.textContent = 'Saving Course...';

            const formData = new FormData(form);
            formData.append('action', 'ccm_admin_create_course');
            formData.append('security', ccm_ajax.nonce);

            fetch(ccm_ajax.ajax_url, { method: 'POST', body: formData })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const alertMsg = document.createElement('div');
                    alertMsg.style.padding = '1rem'; alertMsg.style.marginBottom = '1rem';
                    alertMsg.style.borderRadius = 'var(--ccm-radius-sm)';
                    alertMsg.style.background = '#ecfdf5'; alertMsg.style.color = '#059669';
                    alertMsg.style.border = '1px solid #a7f3d0';
                    alertMsg.textContent = data.data; 
                    
                    form.parentElement.insertBefore(alertMsg, form);
                    form.reset();
                    
                    setTimeout(() => {
                        const courseTab = document.querySelector('.ccm-tab-btn[data-action="ccm_admin_manage_courses"]');
                        if(courseTab) courseTab.click();
                    }, 1500);
                } else {
                    alert('Error: ' + data.data);
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalText;
                }
            })
            .catch(error => {
                alert('Connection error. Please try again.');
                submitBtn.disabled = false;
                submitBtn.textContent = originalText;
            });
        });
    }

   function attachAdminBatchListeners(container) {
        const form = container.querySelector('#ccm-admin-create-batch-form');
        const toggleBtn = container.querySelector('#ccm-toggle-batch-form');
        const cancelBtn = container.querySelector('#ccm-cancel-batch-form');
        const formContainer = container.querySelector('#ccm-add-batch-form-container');

        // 1. Handle Form Toggle UI
        if (toggleBtn && formContainer) {
            toggleBtn.addEventListener('click', function() {
                formContainer.style.display = 'block';
                this.style.display = 'none';
            });
        }
        if (cancelBtn && formContainer && toggleBtn) {
            cancelBtn.addEventListener('click', function() {
                formContainer.style.display = 'none';
                toggleBtn.style.display = 'block';
            });
        }

        // 2. Handle Form Submission
        if (!form) return;
        form.addEventListener('submit', function(e) {
            e.preventDefault(); 
            
            const submitBtn = form.querySelector('button[type="submit"]');
            const originalText = submitBtn.textContent;
            submitBtn.disabled = true;
            submitBtn.textContent = 'Saving Batch...';

            const formData = new FormData(form);
            formData.append('action', 'ccm_admin_create_batch');
            formData.append('security', ccm_ajax.nonce);

            fetch(ccm_ajax.ajax_url, { method: 'POST', body: formData })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const alertMsg = document.createElement('div');
                    alertMsg.style.padding = '1rem'; alertMsg.style.marginBottom = '1rem';
                    alertMsg.style.borderRadius = 'var(--ccm-radius-sm)';
                    alertMsg.style.background = '#ecfdf5'; alertMsg.style.color = '#059669';
                    alertMsg.style.border = '1px solid #a7f3d0';
                    alertMsg.textContent = data.data; 
                    
                    form.parentElement.insertBefore(alertMsg, form);
                    form.reset();
                    
                    setTimeout(() => {
                        const batchTab = document.querySelector('.ccm-tab-btn[data-action="ccm_admin_manage_batches"]');
                        if(batchTab) batchTab.click();
                    }, 1500);
                } else {
                    alert('Error: ' + data.data);
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalText;
                }
            })
            .catch(error => {
                alert('Connection error.');
                submitBtn.disabled = false;
                submitBtn.textContent = originalText;
            });
        });
    }

    function attachAdminUserListeners(container) {
        const form = container.querySelector('#ccm-admin-create-user-form');
        const toggleBtn = container.querySelector('#ccm-toggle-user-form');
        const cancelBtn = container.querySelector('#ccm-cancel-user-form');
        const formContainer = container.querySelector('#ccm-add-user-form-container');

        // 1. Handle Form Toggle UI
        if (toggleBtn && formContainer) {
            toggleBtn.addEventListener('click', function() {
                formContainer.style.display = 'block';
                this.style.display = 'none';
            });
        }
        if (cancelBtn && formContainer && toggleBtn) {
            cancelBtn.addEventListener('click', function() {
                formContainer.style.display = 'none';
                toggleBtn.style.display = 'block';
            });
        }

        // 2. Handle Form Submission
        if (!form) return;
        form.addEventListener('submit', function(e) {
            e.preventDefault(); 
            
            const submitBtn = form.querySelector('button[type="submit"]');
            const originalText = submitBtn.textContent;
            submitBtn.disabled = true;
            submitBtn.textContent = 'Registering...';

            const formData = new FormData(form);
            formData.append('action', 'ccm_admin_create_user');
            formData.append('security', ccm_ajax.nonce);

            fetch(ccm_ajax.ajax_url, { method: 'POST', body: formData })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const alertMsg = document.createElement('div');
                    alertMsg.style.padding = '1rem'; alertMsg.style.marginBottom = '1rem';
                    alertMsg.style.borderRadius = 'var(--ccm-radius-sm)';
                    alertMsg.style.background = '#ecfdf5'; alertMsg.style.color = '#059669';
                    alertMsg.style.border = '1px solid #a7f3d0';
                    alertMsg.textContent = data.data; 
                    
                    form.parentElement.insertBefore(alertMsg, form);
                    form.reset();
                    
                    setTimeout(() => {
                        const userTab = document.querySelector('.ccm-tab-btn[data-action="ccm_admin_manage_users"]');
                        if(userTab) userTab.click();
                    }, 2000);
                } else {
                    alert('Error: ' + data.data);
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalText;
                }
            })
            .catch(error => {
                alert('Connection error.');
                submitBtn.disabled = false;
                submitBtn.textContent = originalText;
            });
        });
    }

});
