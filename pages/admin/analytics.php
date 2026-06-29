<?php
require __DIR__ . '/../../config/config.php';
requireRole(['admin', 'kepala_sekolah']);
require_once __DIR__ . '/../../config/dashboard_analytics.php';

$title = t('dashboard_analytics');

// Get selected grade filter
$selectedGrade = $_GET['grade'] ?? '';

// Initialize analytics
$analytics = new DashboardAnalytics($pdo);
$chartGenerator = new ChartDataGenerator($pdo);

// Get analytics data with grade filter
$stats = $analytics->getDashboardStats($selectedGrade);
$kpis = $analytics->getKPIs($selectedGrade);

// Get chart data with grade filter
$gradeDistributionChart = $chartGenerator->getGradeDistributionChart($selectedGrade);
$attendanceTrendChart = $chartGenerator->getAttendanceTrendChart($selectedGrade);
$subjectPerformanceChart = $chartGenerator->getSubjectPerformanceChart($selectedGrade);
$classComparisonChart = $chartGenerator->getClassComparisonChart($selectedGrade);

ob_start();
?>

<div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
    <h1 class="text-2xl font-semibold"><?php echo t('dashboard_analytics'); ?></h1>
    <form method="get" class="flex items-center gap-2 bg-white p-2 rounded-lg border shadow-sm">
        <label class="text-sm font-semibold text-gray-700">Filter Tingkat:</label>
        <select name="grade" onchange="this.form.submit()" class="border border-gray-300 rounded-md px-3 py-1.5 bg-white text-gray-700 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/25 outline-none font-medium">
            <option value="">Semua Tingkat</option>
            <option value="VII" <?php echo ($selectedGrade === 'VII') ? 'selected' : ''; ?>>Kelas VII</option>
            <option value="VIII" <?php echo ($selectedGrade === 'VIII') ? 'selected' : ''; ?>>Kelas VIII</option>
            <option value="IX" <?php echo ($selectedGrade === 'IX') ? 'selected' : ''; ?>>Kelas IX</option>
        </select>
    </form>
</div>

<!-- KPIs Section -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
    <div class="bg-white border rounded-lg p-6 shadow-sm">
        <div class="flex items-center">
            <div class="flex-shrink-0">
                <div class="w-8 h-8 bg-blue-100 rounded-lg flex items-center justify-center">
                    <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z"></path>
                    </svg>
                </div>
            </div>
            <div class="ml-4">
                <p class="text-sm font-medium text-gray-600"><?php echo t('total_students'); ?></p>
                <p class="text-2xl font-semibold text-gray-900"><?php echo number_format($kpis['overall']['total_students']); ?></p>
            </div>
        </div>
    </div>

    <div class="bg-white border rounded-lg p-6 shadow-sm">
        <div class="flex items-center">
            <div class="flex-shrink-0">
                <div class="w-8 h-8 bg-green-100 rounded-lg flex items-center justify-center">
                    <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
            </div>
            <div class="ml-4">
                <p class="text-sm font-medium text-gray-600"><?php echo t('average_score'); ?></p>
                <p class="text-2xl font-semibold text-gray-900"><?php echo $kpis['overall']['average_score']; ?></p>
            </div>
        </div>
    </div>

    <div class="bg-white border rounded-lg p-6 shadow-sm">
        <div class="flex items-center">
            <div class="flex-shrink-0">
                <div class="w-8 h-8 bg-yellow-100 rounded-lg flex items-center justify-center">
                    <svg class="w-5 h-5 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                    </svg>
                </div>
            </div>
            <div class="ml-4">
                <p class="text-sm font-medium text-gray-600"><?php echo t('passing_rate'); ?></p>
                <p class="text-2xl font-semibold text-gray-900"><?php echo $kpis['overall']['passing_rate']; ?>%</p>
            </div>
        </div>
    </div>

    <div class="bg-white border rounded-lg p-6 shadow-sm">
        <div class="flex items-center">
            <div class="flex-shrink-0">
                <div class="w-8 h-8 bg-purple-100 rounded-lg flex items-center justify-center">
                    <svg class="w-5 h-5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                    </svg>
                </div>
            </div>
            <div class="ml-4">
                <p class="text-sm font-medium text-gray-600"><?php echo t('attendance_rate'); ?></p>
                <p class="text-2xl font-semibold text-gray-900"><?php echo $kpis['attendance']['attendance_rate']; ?>%</p>
            </div>
        </div>
    </div>
</div>

<!-- Charts Section -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
    <!-- Grade Distribution Chart -->
    <div class="bg-white border rounded-lg p-6 shadow-sm">
        <h3 class="text-lg font-semibold mb-4"><?php echo t('grade_distribution'); ?></h3>
        <div class="h-64">
            <canvas id="gradeDistributionChart"></canvas>
        </div>
    </div>

    <!-- Attendance Trend Chart -->
    <div class="bg-white border rounded-lg p-6 shadow-sm">
        <h3 class="text-lg font-semibold mb-4"><?php echo t('attendance_trend'); ?></h3>
        <div class="h-64">
            <canvas id="attendanceTrendChart"></canvas>
        </div>
    </div>

    <!-- Subject Performance Chart -->
    <div class="bg-white border rounded-lg p-6 shadow-sm">
        <h3 class="text-lg font-semibold mb-4"><?php echo t('subject_performance'); ?></h3>
        <div class="h-64">
            <canvas id="subjectPerformanceChart"></canvas>
        </div>
    </div>

    <!-- Class Comparison Chart -->
    <div class="bg-white border rounded-lg p-6 shadow-sm">
        <h3 class="text-lg font-semibold mb-4"><?php echo t('class_comparison'); ?></h3>
        <div class="h-64">
            <canvas id="classComparisonChart"></canvas>
        </div>
    </div>
</div>

<!-- Detailed Analytics Tables -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
    <!-- Top Performing Students -->
    <div class="bg-white border rounded-lg shadow-sm">
        <div class="px-6 py-4 border-b">
            <h3 class="text-lg font-semibold"><?php echo t('top_performing_students'); ?></h3>
        </div>
        <div class="p-6">
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="text-left text-sm font-medium text-gray-500">
                            <th class="pb-3"><?php echo t('student'); ?></th>
                            <th class="pb-3"><?php echo t('average_score'); ?></th>
                            <th class="pb-3"><?php echo t('subjects'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice($stats['academic_performance']['top_students'], 0, 10) as $student): ?>
                        <tr class="border-t">
                            <td class="py-3 font-medium"><?php echo htmlspecialchars($student['name']); ?></td>
                            <td class="py-3"><?php echo number_format($student['avg_score'], 2); ?></td>
                            <td class="py-3"><?php echo $student['subject_count']; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Class Performance -->
    <div class="bg-white border rounded-lg shadow-sm">
        <div class="px-6 py-4 border-b">
            <h3 class="text-lg font-semibold"><?php echo t('class_performance'); ?></h3>
        </div>
        <div class="p-6">
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="text-left text-sm font-medium text-gray-500">
                            <th class="pb-3"><?php echo t('class'); ?></th>
                            <th class="pb-3"><?php echo t('average_score'); ?></th>
                            <th class="pb-3"><?php echo t('passing_rate'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stats['class_comparison']['class_performance'] as $class): ?>
                        <tr class="border-t">
                            <td class="py-3 font-medium"><?php echo htmlspecialchars($class['class_name']); ?></td>
                            <td class="py-3"><?php echo number_format($class['avg_score'], 2); ?></td>
                            <td class="py-3"><?php echo $class['passing_rate']; ?>%</td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
// Chart configurations
const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: {
            position: 'bottom'
        }
    }
};

// Grade Distribution Chart
const gradeDistributionCtx = document.getElementById('gradeDistributionChart').getContext('2d');
new Chart(gradeDistributionCtx, {
    type: 'doughnut',
    data: {
        labels: <?php echo json_encode($gradeDistributionChart['labels']); ?>,
        datasets: [{
            data: <?php echo json_encode($gradeDistributionChart['data']); ?>,
            backgroundColor: <?php echo json_encode($gradeDistributionChart['colors']); ?>,
            borderWidth: 2,
            borderColor: '#fff'
        }]
    },
    options: chartOptions
});

// Attendance Trend Chart
const attendanceTrendCtx = document.getElementById('attendanceTrendChart').getContext('2d');
new Chart(attendanceTrendCtx, {
    type: 'line',
    data: <?php echo json_encode($attendanceTrendChart); ?>,
    options: {
        ...chartOptions,
        scales: {
            y: {
                beginAtZero: true,
                max: 100
            }
        }
    }
});

// Subject Performance Chart
const subjectPerformanceCtx = document.getElementById('subjectPerformanceChart').getContext('2d');
new Chart(subjectPerformanceCtx, {
    type: 'bar',
    data: <?php echo json_encode($subjectPerformanceChart); ?>,
    options: {
        ...chartOptions,
        scales: {
            y: {
                beginAtZero: true,
                max: 100
            }
        }
    }
});

// Class Comparison Chart
const classComparisonCtx = document.getElementById('classComparisonChart').getContext('2d');
new Chart(classComparisonCtx, {
    type: 'bar',
    data: <?php echo json_encode($classComparisonChart); ?>,
    options: {
        ...chartOptions,
        scales: {
            y: {
                beginAtZero: true
            },
            y1: {
                type: 'linear',
                display: true,
                position: 'right',
                beginAtZero: true
            }
        }
    }
});
</script>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
?>
