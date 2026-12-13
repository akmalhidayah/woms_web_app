<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardAdditionalGridUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_defaults_to_service_cost_and_loads_workshop_on_demand(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertSee('id="dashboardTypeSelector"', false)
            ->assertSee('<option value="jasa" selected>DASHBOARD BIAYA JASA</option>', false)
            ->assertSee('value="bengkel"', false)
            ->assertSee('DASHBOARD PEKERJAAN BENGKEL')
            ->assertSee('id="dashboardJasaContent"', false)
            ->assertDontSee('id="dashboardBengkelContent"', false)
            ->assertDontSee('Canvas dashboard pekerjaan bengkel siap dikembangkan.');

        $this->actingAs($admin)
            ->get(route('admin.dashboard', ['dashboard' => 'bengkel']))
            ->assertOk()
            ->assertSee('value="bengkel" selected', false)
            ->assertSee('id="dashboardBengkelContent"', false)
            ->assertSee('id="dashboardWorkshopYear"', false)
            ->assertSee('id="dashboardWorkshopMonth"', false)
            ->assertSee('Penyelesaian Order')
            ->assertSee('Ringkasan Per Regu')
            ->assertSee('Trend Penyelesaian Order')
            ->assertSee('Nilai Pekerjaan Per Regu')
            ->assertSee('Belum ada data nilai pekerjaan pada periode ini.')
            ->assertDontSee('id="dashboardJasaContent"', false);
    }

    public function test_dashboard_displays_overhaul_prognosis_and_top_ten_cost_grids(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertSee('PROGNOSA OVERHAUL')
            ->assertSee('Tonasa 4')
            ->assertSee('Tonasa 5')
            ->assertSee('Tonasa 2\\/3', false)
            ->assertSee('id="overhaulPrognosisChart"', false)
            ->assertSee("label: 'Prognosa Biaya'", false)
            ->assertDontSee('Minor')
            ->assertDontSee('Mayor')
            ->assertSee('TOP TEN PEMICU BIAYA')
            ->assertSee('GENERAL')
            ->assertSee('PEMELIHARAAN')
            ->assertSee('id="topTenGeneralCostChart"', false)
            ->assertSee('id="topTenMaintenanceCostChart"', false)
            ->assertSee('id="monthlyRealizationChart"', false)
            ->assertSee('id="monthlyStartMonth"', false)
            ->assertSee('id="dashboardYear"', false)
            ->assertDontSee('id="monthlyEndYear"', false)
            ->assertSee('display: selectedDashboardYear !== null', false)
            ->assertDontSee('monthly-realization-toggle', false)
            ->assertDontSee("includeTopTen: '1'", false)
            ->assertSee('fetchRealizationData', false)
            ->assertSee('display: true', false)
            ->assertSee('class="main-cost-grid finance-columns"', false)
            ->assertSee('class="maintenance-panel finance-panel finance-panel-mint"', false)
            ->assertSee('class="monthly-realization-panel finance-panel finance-panel-navy"', false)
            ->assertSee('class="top-ten-panel finance-panel finance-panel-navy"', false)
            ->assertSee('class="overhaul-panel finance-panel finance-panel-gold"', false)
            ->assertDontSee('id="topTenCombinedCostChart"', false)
            ->assertSee('Belum ada data HPP pada periode ini.')
            ->assertSee("datasetLabel: 'General'", false)
            ->assertSee("datasetLabel: 'Pemeliharaan'", false)
            ->assertViewHas('overhaulPrognosis', [
                [
                    'key' => 'overhaul_tonasa_2_3',
                    'label' => 'Tonasa 2/3',
                    'amount' => 0,
                ],
                [
                    'key' => 'overhaul_tonasa_4',
                    'label' => 'Tonasa 4',
                    'amount' => 0,
                ],
                [
                    'key' => 'overhaul_tonasa_5',
                    'label' => 'Tonasa 5',
                    'amount' => 0,
                ],
            ])
            ->assertViewHas('topTenCostSections', [])
            ->assertViewHas('topTenMaintenanceCostSections', []);
    }
}
