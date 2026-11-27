export type VeratagAdminPage = 'general' | 'disclosures' | 'synchronization' | 'settings'

export type VeratagAdminConfig = Readonly<{
  cmsDisplayName: string
  extensionKind: string
  currentPage: VeratagAdminPage
  restApiBaseUrl: string
  authentication: Readonly<{ headerName: string; token: string }>
  assetBaseUrl: string
  userLanguage: string
  currentUserDisplayName: string
  channelDashboardUrl: string
  settingsPageUrl: string
  iconsBaseUrl: string
  wordmarkUrl: string
  statusIcons: Readonly<{ failure: string; success: string }>
  formIcons: Readonly<{ selectChevron: string; server: string; userRound: string }>
}>

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value)
}

function stringField(value: Record<string, unknown>, field: string, allowEmpty = false): string {
  const result = value[field]
  if (typeof result !== 'string' || (!allowEmpty && result === ''))
    throw new Error(`Invalid administrator bootstrap: ${field}.`)
  return result
}

export function loadVeratagAdminConfig(): VeratagAdminConfig {
  const raw: unknown = Reflect.get(window, 'veratagAdminConfig')
  if (!isRecord(raw)) throw new Error('Missing administrator bootstrap configuration.')
  const authentication = raw.authentication
  const statusIcons = raw.statusIcons
  const formIcons = raw.formIcons
  if (!isRecord(authentication) || !isRecord(statusIcons) || !isRecord(formIcons)) {
    throw new Error('Invalid administrator authentication or icon configuration.')
  }
  const currentPage = stringField(raw, 'currentPage')
  if (
    currentPage !== 'general' &&
    currentPage !== 'disclosures' &&
    currentPage !== 'synchronization' &&
    currentPage !== 'settings'
  ) {
    throw new Error('Invalid administrator page identifier.')
  }
  const restApiBaseUrl = stringField(raw, 'restApiBaseUrl')
  const url = new URL(restApiBaseUrl, window.location.href)
  if (url.origin !== window.location.origin || !restApiBaseUrl.endsWith('/')) {
    throw new Error('Administrator API URL must be an absolute same-origin URL ending in /.')
  }
  return {
    cmsDisplayName: stringField(raw, 'cmsDisplayName'),
    extensionKind: stringField(raw, 'extensionKind'),
    currentPage,
    restApiBaseUrl,
    authentication: {
      headerName: stringField(authentication, 'headerName'),
      token: stringField(authentication, 'token'),
    },
    assetBaseUrl: stringField(raw, 'assetBaseUrl'),
    userLanguage: stringField(raw, 'userLanguage'),
    currentUserDisplayName: stringField(raw, 'currentUserDisplayName', true),
    channelDashboardUrl: stringField(raw, 'channelDashboardUrl', true),
    settingsPageUrl: stringField(raw, 'settingsPageUrl'),
    iconsBaseUrl: stringField(raw, 'iconsBaseUrl'),
    wordmarkUrl: stringField(raw, 'wordmarkUrl'),
    statusIcons: {
      failure: stringField(statusIcons, 'failure'),
      success: stringField(statusIcons, 'success'),
    },
    formIcons: {
      selectChevron: stringField(formIcons, 'selectChevron'),
      server: stringField(formIcons, 'server'),
      userRound: stringField(formIcons, 'userRound'),
    },
  }
}
