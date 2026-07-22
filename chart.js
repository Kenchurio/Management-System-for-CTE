// ==========================================
// chart.js — Role-aware submission overview
// ==========================================

document.addEventListener('DOMContentLoaded', function() {
    const canvas = document.getElementById('submissionChart');
    if (!canvas) return console.error('Canvas element not found');

    const ctx = canvas.getContext('2d');

    // userRole is set inline in dashboard.php before this script loads
    const isFaculty = (typeof userRole !== 'undefined') && userRole === 'faculty';

    // ── Labels & axis copy ──────────────────────────────────────────────────
    const chartTitle  = isFaculty
        ? 'My Requirements Overview'
        : 'Faculty Submission Overview';

    const yAxisLabel  = isFaculty
        ? 'Requirements'
        : 'Number of Faculty';

    const tooltipUnit = isFaculty
        ? (n) => n + ' requirement' + (n !== 1 ? 's' : '')
        : (n) => n + ' faculty member' + (n !== 1 ? 's' : '');

    // ── Dataset config ──────────────────────────────────────────────────────
    // Faculty: Pending | In Progress | Completed   (no Overdue — already past deadline)
    // Admin/Secretary: Completed | In Progress | Pending | Overdue
    const datasets = isFaculty
        ? [
            {
                label: 'Completed',
                data: [],
                backgroundColor: 'rgba(34, 197, 94, 0.85)',
                borderColor: '#22c55e',
                borderWidth: 1,
                borderRadius: 4
            },
            {
                label: 'In Progress',
                data: [],
                backgroundColor: 'rgba(59, 130, 246, 0.85)',
                borderColor: '#3b82f6',
                borderWidth: 1,
                borderRadius: 4
            },
            {
                label: 'Pending',
                data: [],
                backgroundColor: 'rgba(245, 158, 11, 0.85)',
                borderColor: '#f59e0b',
                borderWidth: 1,
                borderRadius: 4
            }
        ]
        : [
            {
                label: 'Completed',
                data: [],
                backgroundColor: 'rgba(34, 197, 94, 0.85)',
                borderColor: '#22c55e',
                borderWidth: 1,
                borderRadius: 4
            },
            {
                label: 'In Progress',
                data: [],
                backgroundColor: 'rgba(59, 130, 246, 0.85)',
                borderColor: '#3b82f6',
                borderWidth: 1,
                borderRadius: 4
            },
            {
                label: 'Pending',
                data: [],
                backgroundColor: 'rgba(245, 158, 11, 0.85)',
                borderColor: '#f59e0b',
                borderWidth: 1,
                borderRadius: 4
            },
            {
                label: 'Overdue',
                data: [],
                backgroundColor: 'rgba(239, 68, 68, 0.85)',
                borderColor: '#ef4444',
                borderWidth: 1,
                borderRadius: 4
            }
        ];

    const submissionChart = new Chart(ctx, {
        type: 'bar',
        data: { labels: [], datasets },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            interaction: { intersect: false, mode: 'index' },
            plugins: {
                legend: {
                    display: true,
                    position: 'top',
                    align: 'end',
                    labels: {
                        usePointStyle: true,
                        pointStyle: 'circle',
                        padding: 20,
                        font: { size: 13, weight: '600', family: "'Inter', sans-serif" },
                        color: '#475569',
                        boxWidth: 8,
                        boxHeight: 8
                    }
                },
                title: {
                    display: true,
                    text: chartTitle,
                    align: 'start',
                    font: { size: 20, weight: '700', family: "'Inter', sans-serif" },
                    color: '#0f172a',
                    padding: { top: 0, bottom: 24 }
                },
                tooltip: {
                    backgroundColor: 'rgba(15, 23, 42, 0.95)',
                    titleColor: '#fff',
                    bodyColor: '#cbd5e1',
                    borderColor: '#334155',
                    borderWidth: 1,
                    padding: 16,
                    displayColors: true,
                    titleFont: { size: 14, weight: '600', family: "'Inter', sans-serif" },
                    bodyFont: { size: 13, family: "'Inter', sans-serif" },
                    boxWidth: 10,
                    boxHeight: 10,
                    boxPadding: 6,
                    usePointStyle: true,
                    cornerRadius: 8,
                    caretPadding: 10,
                    callbacks: {
                        label: function(context) {
                            let label = context.dataset.label || '';
                            if (label) label += ': ';
                            label += tooltipUnit(context.parsed.y);
                            return label;
                        },
                        title: function(tooltipItems) { return tooltipItems[0].label; }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    stacked: false,
                    ticks: {
                        stepSize: 1,
                        font: { size: 12, family: "'Inter', sans-serif" },
                        color: '#64748b',
                        padding: 8,
                        callback: value => Number.isInteger(value) ? value : null
                    },
                    grid: { color: '#f1f5f9', drawBorder: false, lineWidth: 1 },
                    border: { display: false },
                    title: {
                        display: true,
                        text: yAxisLabel,
                        color: '#94a3b8',
                        font: { size: 12, family: "'Inter', sans-serif" }
                    }
                },
                x: {
                    ticks: {
                        font: { size: 11, weight: '500', family: "'Inter', sans-serif" },
                        color: '#64748b',
                        padding: 8,
                        maxRotation: 30,
                        minRotation: 0,
                        callback: function(val, index) {
                            const label = this.getLabelForValue(index);
                            return label.length > 18 ? label.substring(0, 16) + '…' : label;
                        }
                    },
                    grid: { display: false },
                    border: { display: false }
                }
            },
            layout: { padding: { top: 10, right: 10, bottom: 10, left: 10 } }
        }
    });

    function fetchAndUpdate() {
        fetch('get_submission_data.php?ts=' + new Date().getTime())
            .then(res => res.json())
            .then(data => {
                if (data.error === 'no_active_semester') {
                    ctx.clearRect(0, 0, canvas.width, canvas.height);
                    ctx.font = '600 15px Inter, sans-serif';
                    ctx.fillStyle = '#f59e0b';
                    ctx.textAlign = 'center';
                    ctx.fillText('No active semester set', canvas.width / 2, canvas.height / 2 - 14);
                    ctx.font = '13px Inter, sans-serif';
                    ctx.fillStyle = '#94a3b8';
                    ctx.fillText('An admin must set the active semester in Manage Requirements', canvas.width / 2, canvas.height / 2 + 10);
                    return;
                }
                if (data.error) throw new Error(data.error);

                submissionChart.data.labels = data.labels;

                if (isFaculty) {
                    // 3 datasets: Completed | In Progress | Pending
                    submissionChart.data.datasets[0].data = data.completed;
                    submissionChart.data.datasets[1].data = data.inProgress;
                    submissionChart.data.datasets[2].data = data.pending;
                } else {
                    // 4 datasets: Completed | In Progress | Pending | Overdue
                    submissionChart.data.datasets[0].data = data.completed;
                    submissionChart.data.datasets[1].data = data.inProgress;
                    submissionChart.data.datasets[2].data = data.pending;
                    submissionChart.data.datasets[3].data = data.overdue;
                }

                submissionChart.update();
                addChartSummary(data);

                setTimeout(fetchAndUpdate, 5 * 60 * 1000);
            })
            .catch(err => {
                console.error('Error fetching chart data:', err);
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                ctx.font = '14px Inter, sans-serif';
                ctx.fillStyle = '#ef4444';
                ctx.textAlign = 'center';
                ctx.fillText('Failed to load chart data', canvas.width / 2, canvas.height / 2 - 10);
                ctx.fillStyle = '#94a3b8';
                ctx.font = '12px Inter, sans-serif';
                ctx.fillText('Please refresh the page to try again', canvas.width / 2, canvas.height / 2 + 10);
                setTimeout(fetchAndUpdate, 60 * 60 * 1000);
            });
    }

    fetchAndUpdate();
});

function addChartSummary(data) {
    const chartContainer = document.querySelector('.submission-rate');
    if (!chartContainer) return;
    if (!Array.isArray(data.completed)) return;

    const isFaculty = (typeof userRole !== 'undefined') && userRole === 'faculty';

    const totalCompleted  = data.completed.reduce((a, b) => a + b, 0);
    const totalInProgress = data.inProgress.reduce((a, b) => a + b, 0);
    const totalPending    = data.pending.reduce((a, b) => a + b, 0);
    const totalOverdue    = data.overdue.reduce((a, b) => a + b, 0);

    // Faculty: label counts as "requirements"; Admin/Secretary: label as "faculty"
    const unit = isFaculty ? 'requirement' : 'faculty';

    const overdueCard = isFaculty ? '' : `
        <div class="summary-card">
            <div class="summary-icon" style="background: rgba(239, 68, 68, 0.1); color: #ef4444;">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="15" y1="9" x2="9" y2="15"></line>
                    <line x1="9" y1="9" x2="15" y2="15"></line>
                </svg>
            </div>
            <div class="summary-content">
                <div class="summary-label">Overdue</div>
                <div class="summary-value">${totalOverdue}</div>
            </div>
        </div>`;

    const summaryHTML = `
        <div class="chart-summary">
            <div class="summary-card">
                <div class="summary-icon" style="background: rgba(34, 197, 94, 0.1); color: #22c55e;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                        <polyline points="22 4 12 14.01 9 11.01"></polyline>
                    </svg>
                </div>
                <div class="summary-content">
                    <div class="summary-label">Completed</div>
                    <div class="summary-value">${totalCompleted}</div>
                </div>
            </div>
            <div class="summary-card">
                <div class="summary-icon" style="background: rgba(59, 130, 246, 0.1); color: #3b82f6;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"></circle>
                        <polyline points="12 6 12 12 16 14"></polyline>
                    </svg>
                </div>
                <div class="summary-content">
                    <div class="summary-label">In Progress</div>
                    <div class="summary-value">${totalInProgress}</div>
                </div>
            </div>
            <div class="summary-card">
                <div class="summary-icon" style="background: rgba(245, 158, 11, 0.1); color: #f59e0b;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                </div>
                <div class="summary-content">
                    <div class="summary-label">Pending</div>
                    <div class="summary-value">${totalPending}</div>
                </div>
            </div>
            ${overdueCard}
        </div>
    `;

    const existingSummary = chartContainer.querySelector('.chart-summary');
    if (existingSummary) existingSummary.remove();
    chartContainer.insertAdjacentHTML('beforeend', summaryHTML);
}
