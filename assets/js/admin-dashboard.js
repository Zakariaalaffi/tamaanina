(function () {
    'use strict';

    const canvas =
        document.getElementById(
            'visitsChart'
        );

    if (
        !canvas ||
        typeof window.Chart ===
            'undefined'
    ) {
        return;
    }

    let labels = [];
    let values = [];

    try {
        labels = JSON.parse(
            canvas.dataset.labels || '[]'
        );

        values = JSON.parse(
            canvas.dataset.values || '[]'
        );
    } catch (error) {
        return;
    }

    const context =
        canvas.getContext('2d');

    const gradient =
        context.createLinearGradient(
            0,
            0,
            0,
            320
        );

    gradient.addColorStop(
        0,
        'rgba(15, 118, 110, 0.24)'
    );

    gradient.addColorStop(
        1,
        'rgba(15, 118, 110, 0.01)'
    );

    new window.Chart(
        canvas,
        {
            type: 'line',

            data: {
                labels: labels,

                datasets: [
                    {
                        label: 'الزيارات',
                        data: values,
                        borderColor:
                            '#0f766e',
                        backgroundColor:
                            gradient,
                        borderWidth: 3,
                        pointRadius: 3,
                        pointHoverRadius: 6,
                        pointBackgroundColor:
                            '#ffffff',
                        pointBorderColor:
                            '#0f766e',
                        pointBorderWidth: 2,
                        fill: true,
                        tension: 0.38
                    }
                ]
            },

            options: {
                responsive: true,
                maintainAspectRatio: false,

                interaction: {
                    mode: 'index',
                    intersect: false
                },

                plugins: {
                    legend: {
                        display: false
                    },

                    tooltip: {
                        rtl: true,
                        textDirection: 'rtl',
                        displayColors: false,
                        backgroundColor:
                            '#173333',
                        padding: 12,
                        cornerRadius: 10,

                        callbacks: {
                            label: function (
                                context
                            ) {
                                return (
                                    context
                                        .parsed
                                        .y +
                                    ' زيارة'
                                );
                            }
                        }
                    }
                },

                scales: {
                    x: {
                        border: {
                            display: false
                        },

                        grid: {
                            display: false
                        },

                        ticks: {
                            color: '#7a8798',

                            font: {
                                family:
                                    'Tahoma',
                                size: 11
                            }
                        }
                    },

                    y: {
                        beginAtZero: true,

                        border: {
                            display: false
                        },

                        ticks: {
                            precision: 0,
                            color: '#7a8798',
                            padding: 9,

                            font: {
                                family:
                                    'Tahoma',
                                size: 11
                            }
                        },

                        grid: {
                            color:
                                'rgba(148, 163, 184, 0.15)',
                            drawTicks: false
                        }
                    }
                }
            }
        }
    );
})();
