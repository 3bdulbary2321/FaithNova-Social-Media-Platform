/** The message to show for a failed request: our own check, the server's wording, or a fallback. */
export const requestError = (failure, fallback) => {
  if (failure.userMessage) return failure.userMessage;
  if (failure.response?.status === 429) return 'Too many attempts. Please wait a minute and try again.';
  return failure.response?.data?.message || fallback;
};
