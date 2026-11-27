import { loadVeratagAdminConfig } from '../config/loadVeratagAdminConfig'

/** Mirrors the backend's ChannelVisitorDisclosureLanguageModeKey unique_name values exactly. */
export type ChannelVisitorDisclosureLanguageMode = 'visitor_preferred' | 'server_preferred'

/** Mirrors the backend's LanguageKey enum's bcp47 values exactly. */
export type SupportedDisclosureLanguage =
  | 'bg'
  | 'hr'
  | 'cs'
  | 'da'
  | 'nl'
  | 'en'
  | 'et'
  | 'fi'
  | 'fr'
  | 'de'
  | 'el'
  | 'hu'
  | 'ga'
  | 'it'
  | 'lv'
  | 'lt'
  | 'mt'
  | 'pl'
  | 'pt'
  | 'ro'
  | 'sk'
  | 'sl'
  | 'es'
  | 'sv'

export const SUPPORTED_DISCLOSURE_LANGUAGES: readonly SupportedDisclosureLanguage[] = [
  'bg',
  'hr',
  'cs',
  'da',
  'nl',
  'en',
  'et',
  'fi',
  'fr',
  'de',
  'el',
  'hu',
  'ga',
  'it',
  'lv',
  'lt',
  'mt',
  'pl',
  'pt',
  'ro',
  'sk',
  'sl',
  'es',
  'sv',
]

/**
 * The backend-ground-truth visitor disclosure language settings for this
 * channel, synced via /pull-synchronization. `hasBeenSynced` is false only before
 * the very first successful sync has ever populated these — the admin UI
 * must not show the editable section until this is true, since there is no
 * meaningful local default to show or edit before then.
 */
export type ChannelVisitorDisclosureLanguageSettings = {
  preferredMode: ChannelVisitorDisclosureLanguageMode | ''
  fallbackLanguageBcp47: SupportedDisclosureLanguage | ''
  hasBeenSynced: boolean
}

type SettingsResponse = {
  apiKey: string
  channelDashboardUrl: string
  channelDisplayName: string
  channelVisitorDisclosureLanguageSettings: ChannelVisitorDisclosureLanguageSettings
  compatibility: CompatibilityStatus
  hasConnectedSuccessfullyAtLeastOnce: boolean
  /** Setup checklist from hosts that need one-time setup; absent on hosts that do not. */
  hostSetup?: HostSetupStatus
  lastPullSynchronizationStatus: PullSynchronizationAttemptStatus
  veratagDashboardBaseUrl: string
}

/** Whether this extension's own release is still accepted by the backend — see CompatibilityCheckApiService. */
export type CompatibilityStatus = {
  status: 'ok' | 'update_required' | 'disabled'
  message: string | null
}


type VerificationFileState = { exists: boolean; token: string; url: string }

export type HostSetupCheck = {
  id: string
  label: string
  state: 'ok' | 'warning' | 'action_required'
  detail: string
}

/** Host-provided setup checklist. The host words every string; the UI only renders them. */
export type HostSetupStatus = {
  title: string
  checks: HostSetupCheck[]
  actionLabel: string
  actionRequired: boolean
}

type PullSynchronizationAttemptStatus = {
  httpResponseCode: number
  httpStatusText: string
  message: string
  ok: boolean
  receivedDisclosureEntryCount: number | null
  statusSource: 'local-plugin' | 'remote-backend-response' | 'remote-http-protocol'
  updated_at: string
}

const EMPTY_PULL_SYNCHRONIZATION_STATUS: PullSynchronizationAttemptStatus = {
  httpResponseCode: 0,
  httpStatusText: '',
  message: '',
  ok: false,
  receivedDisclosureEntryCount: null,
  statusSource: 'local-plugin',
  updated_at: '',
}

type PullSynchronizationStatusResponse = {
  entryCount: number | null
  lastPullSynchronizationStatus: PullSynchronizationAttemptStatus
  nextPullSynchronizationAt: string | null
  storedContentCount: number
  storedContentSynchronizedAt: string | null
}

type PullSynchronizationRunResponse = PullSynchronizationStatusResponse & {
  batchId: number | null
  message: string
  ok: boolean
}

type SettingsUpdatePayload = {
  apiKey?: string
}

type RawRenderScriptStatus = {
  fileName: string
  requiredVersion: string
  cachedVersion: string | null
  lastFetchOk: boolean
  lastFetchErrorMessage: string | null
  lastFetchAt: string | null
}

type RenderScriptSyncStatusResponse = {
  ok: boolean
  message: string
  statuses: RawRenderScriptStatus[]
}

type RawIssue = {
  id: number | null
  reason: string
  impact: string
  message: string
  detectedAt: string | null
}

type RawEmbeddedPushApiStatus = {
  configured: boolean
  enabled: boolean
  hasSecret: boolean
  secretStub: string | null
  lastPushAttemptAt: string | null
  lastPushAttemptStatus: string | null
  lastPushAttemptStatusMessage: string | null
  lastSuccessfulPushAt: string | null
  lastSuccessfulPushMessage: string | null
}

type RawConfigurationEntry = {
  name: string
  issues: RawIssue[]
  placementRefs: string[]
  slots: Record<string, Record<string, { templateRef: string } | { custom: string }>>
}

type RawPlacementEntry = {
  name: string
  issues: RawIssue[]
  schema: { schemaName: string; schemaVersion: string }
  renderScript: { fileName: string; scriptReleaseVersion: string }
  rawParams: unknown
  slotBindings: Record<string, string>
}

type RawTextTemplateEntry = {
  name: string
  issues: RawIssue[]
  texts: Record<string, string>
}

type RawContentItem = {
  contentId: string
  contentType: string
  contentHtmlTag: string
  contentDisplay: unknown
  disclosureType: string | null
  configurationRef: string | null
  shouldBeDisclosed: boolean | null
  issues: RawIssue[]
}

type RawPage = { pageUrl: string; content: RawContentItem[] }

export type ContentOverviewIssue = RawIssue

export type ContentOverviewItem = {
  id: string
  pageUrl: string
  contentType: string
  contentHtmlTag: string
  contentDisplay: unknown
  disclosureType: string | null
  configurationRef: string | null
  configurationName: string | null
  isDisclosed: boolean | null
  issues: ContentOverviewIssue[]
}

export type ContentOverviewPage = {
  content: ContentOverviewItem[]
  totalPages: number
  totalElements: number
  pageNumber: number
  pageSize: number
  first: boolean
  last: boolean
  numberOfElements: number
  empty: boolean
}

export type ContentOverviewPageUrlOption = { pageUrl: string; contentCount: number }

export type ContentOverviewSortField =
  | 'ADDED_ORDER'
  | 'CONTENT_TYPE'
  | 'DISCLOSURE_TYPE'
  | 'PAGE_URL'
export type ContentOverviewSortDirection = 'asc' | 'desc'

export type ContentOverviewQuery = {
  searchText: string
  contentTypes: readonly string[]
  disclosureTypes: readonly string[]
  pageUrls: readonly string[]
  isDisclosed: boolean | null
  issueImpacts: readonly string[]
  sortBy: ContentOverviewSortField | null
  sortDir: ContentOverviewSortDirection
  pageNumber: number
  pageSize: number
}

/** Mirrors the backend's CmsPluginChannelPathsDto — every value is a path relative to veratagDashboardBaseUrl. */
type RawChannelPaths = {
  channelDashboardPath: string
  channelDisclosureConfigurationsPath: string
  channelDisclosureTextTemplatesPath: string
  channelDisclosurePlacementsPath: string
  channelContentManagementPath: string
  channelSettingsPath: string
}

type RawDisclosuresResponse = {
  channelDetails: {
    displayName: string | null
    paths: RawChannelPaths
    pushApiStatus: RawEmbeddedPushApiStatus | null
  }
  configurations: Record<string, RawConfigurationEntry>
  placements: Record<string, RawPlacementEntry>
  textTemplates: Record<string, RawTextTemplateEntry>
  pages: RawPage[]
}

type PushApiStatus = {
  configured: boolean
  enabled: boolean
  endpointUrl: string | null
  hasCredential: boolean
  secretStub: string | null
  lastPushAttemptAt: string | null
  lastPushAttemptStatus: 'SUCCESS' | 'FAILURE' | null
  lastPushAttemptStatusMessage: string | null
  lastSuccessfulPushAt: string | null
  lastSuccessfulPushMessage: string | null
  /** The real, fixed {uiText.hostSiteTerm} REST route pushes are received at (see PushApiReceivingRouteRegistrar) — always present, independent of `configured`/`endpointUrl`. */
  receivingUrl: string
}

type PushReceivedLogEntry = {
  id: number
  receivedAt: string
  instruction: string
  ref: string | null
  appliedSuccessfully: boolean
  errorMessage: string | null
}

export type PushReceivedLogPage = {
  content: PushReceivedLogEntry[]
  totalPages: number
  totalElements: number
  pageNumber: number
  pageSize: number
  first: boolean
  last: boolean
  numberOfElements: number
  empty: boolean
}

const EMPTY_PUSH_API_STATUS: PushApiStatus = {
  configured: false,
  enabled: false,
  endpointUrl: null,
  hasCredential: false,
  secretStub: null,
  lastPushAttemptAt: null,
  lastPushAttemptStatus: null,
  lastPushAttemptStatusMessage: null,
  lastSuccessfulPushAt: null,
  lastSuccessfulPushMessage: null,
  receivingUrl: '',
}

function dispatchSettingsUpdatedEvent(settings: SettingsResponse): void {
  window.dispatchEvent(
    new CustomEvent<SettingsResponse>('veratag:settings-updated', { detail: settings }),
  )
}

type Guard<T> = (value: unknown) => value is T

function object(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}
function string(value: unknown): value is string {
  return typeof value === 'string'
}
function boolean(value: unknown): value is boolean {
  return typeof value === 'boolean'
}
function number(value: unknown): value is number {
  return typeof value === 'number' && Number.isFinite(value)
}
function nullable<T>(guard: Guard<T>): Guard<T | null> {
  return (value): value is T | null => value === null || guard(value)
}
function list<T>(guard: Guard<T>): Guard<T[]> {
  return (value): value is T[] => Array.isArray(value) && value.every(guard)
}
function recordValues<T>(guard: Guard<T>): Guard<Record<string, T>> {
  return (value): value is Record<string, T> => object(value) && Object.values(value).every(guard)
}
function property<T>(value: Record<string, unknown>, key: string, guard: Guard<T>): boolean {
  return guard(value[key])
}
function optional<T>(value: Record<string, unknown>, key: string, guard: Guard<T>): boolean {
  return value[key] === undefined || guard(value[key])
}
function isLanguage(value: unknown): value is ChannelVisitorDisclosureLanguageSettings {
  return (
    object(value) &&
    (value.preferredMode === '' ||
      value.preferredMode === 'visitor_preferred' ||
      value.preferredMode === 'server_preferred') &&
    (value.fallbackLanguageBcp47 === '' ||
      SUPPORTED_DISCLOSURE_LANGUAGES.some(
        (language) => language === value.fallbackLanguageBcp47,
      )) &&
    boolean(value.hasBeenSynced)
  )
}
function isAttempt(value: unknown): value is PullSynchronizationAttemptStatus {
  return (
    object(value) &&
    number(value.httpResponseCode) &&
    string(value.httpStatusText) &&
    string(value.message) &&
    boolean(value.ok) &&
    nullable(number)(value.receivedDisclosureEntryCount) &&
    string(value.updated_at) &&
    (value.statusSource === 'local-plugin' ||
      value.statusSource === 'remote-backend-response' ||
      value.statusSource === 'remote-http-protocol')
  )
}
function isCompatibility(value: unknown): value is CompatibilityStatus {
  return (
    object(value) &&
    (value.status === 'ok' || value.status === 'update_required' || value.status === 'disabled') &&
    nullable(string)(value.message)
  )
}
function isHostSetupCheck(value: unknown): value is HostSetupCheck {
  return (
    object(value) &&
    string(value.id) &&
    string(value.label) &&
    string(value.detail) &&
    (value.state === 'ok' || value.state === 'warning' || value.state === 'action_required')
  )
}
function isHostSetup(value: unknown): value is HostSetupStatus {
  return (
    object(value) &&
    string(value.title) &&
    list(isHostSetupCheck)(value.checks) &&
    string(value.actionLabel) &&
    boolean(value.actionRequired)
  )
}
function isSettings(value: unknown): value is SettingsResponse {
  return (
    object(value) &&
    string(value.apiKey) &&
    string(value.channelDashboardUrl) &&
    string(value.channelDisplayName) &&
    isLanguage(value.channelVisitorDisclosureLanguageSettings) &&
    isCompatibility(value.compatibility) &&
    boolean(value.hasConnectedSuccessfullyAtLeastOnce) &&
    isAttempt(value.lastPullSynchronizationStatus) &&
    string(value.veratagDashboardBaseUrl) &&
    optional(value, 'hostSetup', isHostSetup)
  )
}

function isVerificationResponse(
  value: unknown,
): value is { verificationFile: VerificationFileState } {
  if (!object(value) || !object(value.verificationFile)) return false
  const file = value.verificationFile
  return boolean(file.exists) && string(file.token) && string(file.url)
}
function isPullStatus(value: unknown): value is PullSynchronizationStatusResponse {
  return (
    object(value) &&
    nullable(number)(value.entryCount) &&
    isAttempt(value.lastPullSynchronizationStatus) &&
    nullable(string)(value.nextPullSynchronizationAt) &&
    number(value.storedContentCount) &&
    nullable(string)(value.storedContentSynchronizedAt)
  )
}
function isPullRun(value: unknown): value is PullSynchronizationRunResponse {
  if (!isPullStatus(value) || !('batchId' in value) || !('message' in value) || !('ok' in value))
    return false
  return nullable(number)(value.batchId) && string(value.message) && boolean(value.ok)
}
function isIssue(value: unknown): value is RawIssue {
  return (
    object(value) &&
    nullable(number)(value.id) &&
    string(value.reason) &&
    string(value.impact) &&
    string(value.message) &&
    nullable(string)(value.detectedAt)
  )
}
function isConfiguration(value: unknown): value is RawConfigurationEntry {
  return (
    object(value) &&
    string(value.name) &&
    list(isIssue)(value.issues) &&
    list(string)(value.placementRefs) &&
    recordValues(
      recordValues(
        (slot): slot is { templateRef: string } | { custom: string } =>
          object(slot) && (string(slot.templateRef) || string(slot.custom)),
      ),
    )(value.slots)
  )
}
function isPlacement(value: unknown): value is RawPlacementEntry {
  return (
    object(value) &&
    string(value.name) &&
    list(isIssue)(value.issues) &&
    object(value.schema) &&
    string(value.schema.schemaName) &&
    string(value.schema.schemaVersion) &&
    object(value.renderScript) &&
    string(value.renderScript.fileName) &&
    string(value.renderScript.scriptReleaseVersion) &&
    value.rawParams !== undefined &&
    recordValues(string)(value.slotBindings)
  )
}
function isTextTemplate(value: unknown): value is RawTextTemplateEntry {
  return (
    object(value) &&
    string(value.name) &&
    list(isIssue)(value.issues) &&
    recordValues(string)(value.texts)
  )
}
function isContentItem(value: unknown): value is RawContentItem {
  return (
    object(value) &&
    string(value.contentId) &&
    string(value.contentType) &&
    string(value.contentHtmlTag) &&
    value.contentDisplay !== undefined &&
    nullable(string)(value.disclosureType) &&
    nullable(string)(value.configurationRef) &&
    nullable(boolean)(value.shouldBeDisclosed) &&
    list(isIssue)(value.issues)
  )
}
function isRawPage(value: unknown): value is RawPage {
  return object(value) && string(value.pageUrl) && list(isContentItem)(value.content)
}
function isRawPaths(value: unknown): value is RawChannelPaths {
  return (
    object(value) &&
    [
      'channelDashboardPath',
      'channelDisclosureConfigurationsPath',
      'channelDisclosureTextTemplatesPath',
      'channelDisclosurePlacementsPath',
      'channelContentManagementPath',
      'channelSettingsPath',
    ].every((key) => property(value, key, string))
  )
}
function isRawEmbeddedPush(value: unknown): value is RawEmbeddedPushApiStatus {
  return (
    object(value) &&
    boolean(value.configured) &&
    boolean(value.enabled) &&
    boolean(value.hasSecret) &&
    nullable(string)(value.secretStub) &&
    nullable(string)(value.lastPushAttemptAt) &&
    nullable(string)(value.lastPushAttemptStatus) &&
    nullable(string)(value.lastPushAttemptStatusMessage) &&
    nullable(string)(value.lastSuccessfulPushAt) &&
    nullable(string)(value.lastSuccessfulPushMessage)
  )
}
function isRawDisclosures(value: unknown): value is RawDisclosuresResponse {
  return (
    object(value) &&
    object(value.channelDetails) &&
    nullable(string)(value.channelDetails.displayName) &&
    isRawPaths(value.channelDetails.paths) &&
    nullable(isRawEmbeddedPush)(value.channelDetails.pushApiStatus) &&
    recordValues(isConfiguration)(value.configurations) &&
    recordValues(isPlacement)(value.placements) &&
    recordValues(isTextTemplate)(value.textTemplates) &&
    list(isRawPage)(value.pages)
  )
}
function isOverviewItem(value: unknown): value is ContentOverviewItem {
  return (
    object(value) &&
    string(value.id) &&
    string(value.pageUrl) &&
    string(value.contentType) &&
    string(value.contentHtmlTag) &&
    value.contentDisplay !== undefined &&
    nullable(string)(value.disclosureType) &&
    nullable(string)(value.configurationRef) &&
    nullable(string)(value.configurationName) &&
    nullable(boolean)(value.isDisclosed) &&
    list(isIssue)(value.issues)
  )
}
function isPageFields(value: Record<string, unknown>): boolean {
  return (
    number(value.totalPages) &&
    number(value.totalElements) &&
    number(value.pageNumber) &&
    number(value.pageSize) &&
    boolean(value.first) &&
    boolean(value.last) &&
    number(value.numberOfElements) &&
    boolean(value.empty)
  )
}
function isContentOverviewPage(value: unknown): value is ContentOverviewPage {
  return object(value) && isPageFields(value) && list(isOverviewItem)(value.content)
}
function isPageUrls(value: unknown): value is { pageUrls: ContentOverviewPageUrlOption[] } {
  return (
    object(value) &&
    list(
      (entry): entry is ContentOverviewPageUrlOption =>
        object(entry) && string(entry.pageUrl) && number(entry.contentCount),
    )(value.pageUrls)
  )
}
function isRendererStatus(value: unknown): value is RawRenderScriptStatus {
  return (
    object(value) &&
    string(value.fileName) &&
    string(value.requiredVersion) &&
    nullable(string)(value.cachedVersion) &&
    boolean(value.lastFetchOk) &&
    nullable(string)(value.lastFetchErrorMessage) &&
    nullable(string)(value.lastFetchAt)
  )
}
function isRenderResponse(value: unknown): value is RenderScriptSyncStatusResponse {
  return (
    object(value) &&
    boolean(value.ok) &&
    string(value.message) &&
    list(isRendererStatus)(value.statuses)
  )
}
function isPushStatus(value: unknown): value is PushApiStatus {
  return (
    object(value) &&
    boolean(value.configured) &&
    boolean(value.enabled) &&
    nullable(string)(value.endpointUrl) &&
    boolean(value.hasCredential) &&
    nullable(string)(value.secretStub) &&
    nullable(string)(value.lastPushAttemptAt) &&
    (value.lastPushAttemptStatus === null ||
      value.lastPushAttemptStatus === 'SUCCESS' ||
      value.lastPushAttemptStatus === 'FAILURE') &&
    nullable(string)(value.lastPushAttemptStatusMessage) &&
    nullable(string)(value.lastSuccessfulPushAt) &&
    nullable(string)(value.lastSuccessfulPushMessage) &&
    string(value.receivingUrl)
  )
}
function isReset(value: unknown): value is UnregisterFromChannelResult {
  return object(value) && boolean(value.ok) && nullable(string)(value.backendRemovalWarning)
}
function isLogEntry(value: unknown): value is PushReceivedLogEntry {
  return (
    object(value) &&
    number(value.id) &&
    string(value.receivedAt) &&
    string(value.instruction) &&
    nullable(string)(value.ref) &&
    boolean(value.appliedSuccessfully) &&
    nullable(string)(value.errorMessage)
  )
}
function isLogPage(value: unknown): value is PushReceivedLogPage {
  return object(value) && isPageFields(value) && list(isLogEntry)(value.content)
}

function decodeBridgeResponse<T>(response: unknown, guard: Guard<T>): T {
  if (!guard(response)) throw new Error('Unexpected administrator API response shape.')
  return response
}

async function requestAdminUiBridge<TResponse>(
  path: string,
  init: RequestInit,
  guard: Guard<TResponse>,
): Promise<TResponse> {
  const config = loadVeratagAdminConfig()
  const response = await fetch(`${config.restApiBaseUrl}${path}`, {
    ...init,
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      [config.authentication.headerName]: config.authentication.token,
      ...(init?.headers ?? {}),
    },
  })

  const responseData: unknown = await response.json()
  if (!response.ok) {
    const message =
      typeof responseData === 'object' &&
      responseData !== null &&
      'message' in responseData &&
      typeof responseData.message === 'string'
        ? responseData.message
        : 'Request failed.'
    throw new Error(message)
  }
  return decodeBridgeResponse(responseData, guard)
}

export async function loadAdminSettings(): Promise<SettingsResponse> {
  const response = await requestAdminUiBridge<SettingsResponse>(
    'settings',
    { method: 'GET' },
    isSettings,
  )
  dispatchSettingsUpdatedEvent(response)
  return response
}

export async function updateAdminSettings(
  payload: SettingsUpdatePayload,
): Promise<SettingsResponse> {
  const response = await requestAdminUiBridge<SettingsResponse>(
    'settings',
    {
      body: JSON.stringify(payload),
      method: 'POST',
    },
    isSettings,
  )
  dispatchSettingsUpdatedEvent(response)
  return response
}

export async function updateVisitorDisclosureLanguageSettings(
  preferredMode: ChannelVisitorDisclosureLanguageMode,
  fallbackLanguageBcp47: SupportedDisclosureLanguage,
): Promise<ChannelVisitorDisclosureLanguageSettings> {
  return requestAdminUiBridge(
    'visitor-disclosure-language-settings',
    {
      body: JSON.stringify({ preferredMode, fallbackLanguageBcp47 }),
      method: 'PUT',
    },
    isLanguage,
  )
}

/** Runs the host's one-click setup action and returns the refreshed checklist. */
export async function runHostSetup(): Promise<HostSetupStatus> {
  return requestAdminUiBridge(
    'host-setup',
    { body: JSON.stringify({}), method: 'POST' },
    isHostSetup,
  )
}

export async function loadVerificationFile(): Promise<{ verificationFile: VerificationFileState }> {
  return requestAdminUiBridge('verification-file', { method: 'GET' }, isVerificationResponse)
}
export async function configureVerificationFile(
  verificationFileToken: string,
): Promise<{ verificationFile: VerificationFileState }> {
  return requestAdminUiBridge(
    'verification-file',
    {
      body: JSON.stringify({ verificationFileToken }),
      method: 'POST',
    },
    isVerificationResponse,
  )
}
export async function removeVerificationFile(): Promise<{
  verificationFile: VerificationFileState
}> {
  return requestAdminUiBridge('verification-file', { method: 'DELETE' }, isVerificationResponse)
}

export async function runPullSynchronization(): Promise<PullSynchronizationRunResponse> {
  return requestAdminUiBridge(
    'pull-synchronization/run',
    {
      body: JSON.stringify({}),
      method: 'POST',
    },
    isPullRun,
  )
}
export async function loadPullSynchronizationStatus(): Promise<PullSynchronizationStatusResponse> {
  return requestAdminUiBridge('pull-synchronization/status', { method: 'GET' }, isPullStatus)
}
export async function loadRawDisclosures(): Promise<RawDisclosuresResponse> {
  return requestAdminUiBridge('raw-disclosures', { method: 'GET' }, isRawDisclosures)
}

function buildContentOverviewQueryString(query: ContentOverviewQuery): string {
  const params = new URLSearchParams()
  if (query.searchText.trim() !== '') params.set('searchText', query.searchText.trim())
  for (const contentType of query.contentTypes) params.append('contentType[]', contentType)
  for (const disclosureType of query.disclosureTypes)
    params.append('disclosureType[]', disclosureType)
  for (const pageUrl of query.pageUrls) params.append('pageUrl[]', pageUrl)
  if (query.isDisclosed !== null) params.set('isDisclosed', String(query.isDisclosed))
  for (const issueImpact of query.issueImpacts) params.append('issueImpact[]', issueImpact)
  if (query.sortBy !== null) {
    params.set('sortBy', query.sortBy)
    params.set('sortDir', query.sortDir)
  }
  params.set('pageNumber', String(query.pageNumber))
  params.set('pageSize', String(query.pageSize))
  return params.toString()
}

export async function loadContentOverviewPage(
  query: ContentOverviewQuery,
): Promise<ContentOverviewPage> {
  return requestAdminUiBridge(
    `content-overview?${buildContentOverviewQueryString(query)}`,
    {
      method: 'GET',
    },
    isContentOverviewPage,
  )
}

export async function loadContentOverviewPageUrls(): Promise<{
  pageUrls: ContentOverviewPageUrlOption[]
}> {
  return requestAdminUiBridge('content-overview/page-urls', { method: 'GET' }, isPageUrls)
}

export async function loadRenderScriptSyncStatus(): Promise<RenderScriptSyncStatusResponse> {
  return requestAdminUiBridge('render-script-sync/status', { method: 'GET' }, isRenderResponse)
}
export async function runRenderScriptSync(): Promise<RenderScriptSyncStatusResponse> {
  return requestAdminUiBridge(
    'render-script-sync/pull',
    {
      body: JSON.stringify({}),
      method: 'POST',
    },
    isRenderResponse,
  )
}

export async function loadPushApiStatus(): Promise<PushApiStatus> {
  return requestAdminUiBridge('push-api', { method: 'GET' }, isPushStatus)
}
export async function configurePushApi(): Promise<PushApiStatus> {
  return requestAdminUiBridge('push-api', { body: JSON.stringify({}), method: 'PUT' }, isPushStatus)
}
export async function setPushApiEnabled(enabled: boolean): Promise<PushApiStatus> {
  return requestAdminUiBridge(
    'push-api/enabled',
    {
      body: JSON.stringify({ enabled }),
      method: 'PATCH',
    },
    isPushStatus,
  )
}
export async function removePushApi(): Promise<PushApiStatus> {
  return requestAdminUiBridge('push-api', { method: 'DELETE' }, isPushStatus)
}

export type UnregisterFromChannelResult = {
  ok: boolean
  backendRemovalWarning: string | null
}

/**
 * Tells the backend to remove this channel's push API configuration, then
 * resets this extension's own local state back to exactly how it was on a
 * fresh install — same local reset an authenticated CHANNEL_DELETE push
 * from the backend would trigger. After this resolves, every other
 * settings/status value this admin UI holds is stale and the page should
 * reload or re-fetch everything from scratch.
 */
export async function unregisterFromChannel(): Promise<UnregisterFromChannelResult> {
  return requestAdminUiBridge(
    'unregister-from-channel',
    {
      body: JSON.stringify({}),
      method: 'POST',
    },
    isReset,
  )
}
export async function loadPushReceivedLogPage(
  pageNumber: number,
  pageSize: number,
): Promise<PushReceivedLogPage> {
  return requestAdminUiBridge(
    `push-api/recent?pageNumber=${encodeURIComponent(String(pageNumber))}&pageSize=${encodeURIComponent(String(pageSize))}`,
    { method: 'GET' },
    isLogPage,
  )
}
export async function loadPushReceivedLog(limit = 50): Promise<PushReceivedLogEntry[]> {
  const page = await loadPushReceivedLogPage(1, limit)
  return page.content
}

export { EMPTY_PUSH_API_STATUS, EMPTY_PULL_SYNCHRONIZATION_STATUS }
export type {
  PullSynchronizationStatusResponse,
  PushApiStatus,
  PushReceivedLogEntry,
  RawChannelPaths,
  RawConfigurationEntry,
  RawContentItem,
  RawDisclosuresResponse,
  RawEmbeddedPushApiStatus,
  RawIssue,
  RawPage,
  RawPlacementEntry,
  RawRenderScriptStatus,
  RawTextTemplateEntry,
  RenderScriptSyncStatusResponse,
  SettingsResponse,
  PullSynchronizationRunResponse,
  PullSynchronizationAttemptStatus,
  VerificationFileState,
}
