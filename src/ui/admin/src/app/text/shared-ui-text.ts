export type SharedUiText = Readonly<{
  browserTitle: string
  welcomeIntro: string
  welcomeHowItWorksHeading: string
  welcomeSynchronization: string
  welcomeServing: string
  overviewSiteContext: string
  setupMissingKey: string
  setupConnectInstruction: string
  pullKeyPurpose: string
  pullKeyRequired: string
  pullKeyOnSave: string
  verificationHostedNote: string
  verificationConnectInstruction: string
  verificationAutoCreate: string
  verificationKeepAccessNote: string
  contentOverviewIntro: string
  contentOverviewEmpty: string
  renderCacheIntro: string
  renderCacheUsage: string
  syncPullIntro: string
  syncPullMissingKey: string
  syncPullNextRun: string
  syncPushIntro: string
  pushSecretSiteScope: string
  pushReceivingUrlIntro: string
  languageSitePreferred: string
  languageFallbackExplanation: string
  resetDialogTitle: string
  resetDialogBody: string
  resetSuccess: string
  resetRemoteWarning: string
  resetFailure: string
  resetHeading: string
  resetIntro: string
  resetDataDeletion: string
  resetRemoteCaveat: string
  resetReconnect: string
  resetButton: string
  mockPushEndpointDescription: string
  debugCurrentServerTime: string
  hostExtensionTerm: string
  hostSiteTerm: string
}>

import { contaoUiText } from './host-ui-text'

export const uiText: SharedUiText = contaoUiText
