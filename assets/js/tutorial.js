/**
 * wisGrad CRM Interactive Guided Tour
 * 100% Lead-Only CRM Walkthrough aligned with all 4 Client Roles:
 * - Super Admin (Dr. Arthur Vance)
 * - Team Leader (Sarah Jenkins)
 * - Counselor / Advisor (Michael Chang)
 * - Operations / Accessor (Emily Watson)
 */
(function() {
  'use strict';

  const STORAGE_KEY = 'wisgrad_crm_tour_state';

  const ROLE_TOURS = {
    super_admin: [
      {
        target: '#sidebar-brand-header',
        title: 'wisGrad CRM Identity & Role Hierarchy',
        description: 'Welcome to wisGrad CRM — your 100% lead-focused Customer Relationship Management platform supporting Multi-Role switching across Super Admin, Team Leader, Counselor / Advisor, and Operations / Accessor.',
        url: 'dashboard/index.php'
      },
      {
        target: '#top-tasks-bar-btn',
        title: 'Top Header Tasks Bar & 1-Click Update',
        description: 'Use the Top Header Tasks Bar to check active follow-up worklists at any time, and click the green Update button to submit lead status changes or log call outcomes from any page.',
        url: 'dashboard/index.php'
      },
      {
        target: '#sidebar-nav-leads',
        title: 'Leads Directory & Region Querying',
        description: 'Search and filter leads by Region Identifiers (REG-01, REG-02), Central Zone density vs Outer Zone, Prospectivity (Hot/Warm/Cold), and Phone Verification status.',
        url: 'leads/index.php'
      },
      {
        target: '#sidebar-nav-web-leads',
        title: 'Social Media Leads Ingestion',
        description: 'Triage inbound leads from Meta Ads, Instagram, Google Ads, and TikTok Ads and route them directly to counselors by region.',
        url: 'data/web_leads.php'
      },
      {
        target: '#sidebar-nav-tasks',
        title: '4-Stage Follow-Up Lifecycle',
        description: 'Manage all follow-ups systematically across New / First Follow-Up, Scheduled Follow-Ups, Pending Follow-Ups Backlog, and Long-Cycle Follow-Ups.',
        url: 'tasks/index.php'
      },
      {
        target: '#sidebar-nav-call-data',
        title: 'Call Data Integration Center',
        description: 'Review all inbound and outbound calls, connection outcomes, durations, and call notes linked directly to lead profiles.',
        url: 'followups/call_data.php'
      }
    ]
  };

  ROLE_TOURS.team_leader = ROLE_TOURS.super_admin;
  ROLE_TOURS.counselor = ROLE_TOURS.super_admin;
  ROLE_TOURS.operations = ROLE_TOURS.super_admin;

  window.startInteractiveTutorial = function() {
    if (typeof window.openUserManualModal === 'function') {
      window.openUserManualModal();
      return;
    }
    const steps = ROLE_TOURS.super_admin;
    alert(steps.map((s, i) => `${i + 1}. ${s.title}: ${s.description}`).join('\n\n'));
  };

  // Clear stale legacy UniCRM tutorial state if any exists
  try {
    localStorage.removeItem('unicrm_tutorial_state');
    localStorage.removeItem(STORAGE_KEY);
  } catch (e) {}
})();
